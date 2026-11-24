<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CarListing;
use App\Entity\ListingImage;
use App\Entity\User;
use App\Enum\ListingStatus;
use App\Enum\SellerType;
use App\Exception\InvalidListingStatusTransitionException;
use App\Form\ListingData;
use App\Form\ListingType;
use App\Repository\CarListingRepository;
use App\Security\ListingVoter;
use App\Service\ListingPhotoStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A member's listings: publishing one, then sending it for review, marking it sold or deleting it.
 * Everything here needs a signed-in member (access_control in security.yaml); the actions on an existing
 * listing also ask ListingVoter, so nobody can act on somebody else's listing by changing the id.
 * A listing can be edited while it is a draft, waiting for review, refused, or published (a published listing that
 * is edited goes back to the moderators: what they approved is not what is now written).
 */
final class SellController extends AbstractController
{
    /** The statuses in which a listing can still be edited: the others (sold, suspended, expired) are closed. */
    private const EDITABLE = [ListingStatus::DRAFT, ListingStatus::PENDING, ListingStatus::REJECTED, ListingStatus::PUBLISHED];

    #[Route('/annonces/nouvelle', name: 'listing_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        ListingPhotoStorage $photoStorage,
        TranslatorInterface $translator,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $data = new ListingData();
        $data->contactPhone = $user->getPhone();
        $form = $this->createForm(ListingType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Every photo is checked and stored first: if one cannot be read, nothing is saved.
            $filenames = [];
            try {
                foreach ($data->photos as $photo) {
                    $filenames[] = $photoStorage->store($photo);
                }
            } catch (\InvalidArgumentException) {
                $this->deletePhotos($photoStorage, $filenames);
                $form->get('photos')->addError(new FormError($translator->trans('listing_photos.unreadable', [], 'validators')));

                return $this->renderForm($form, $user);
            }

            // The form is valid, so these fields are filled in.
            $listing = new CarListing(
                $user,
                $data->carModel,
                (string) $data->title,
                (int) $data->price,
                (int) $data->year,
                (int) $data->mileage,
                $data->fuelType,
                $data->transmission,
                $data->bodyType,
                $data->condition,
                (string) $data->city,
            );
            $listing
                ->setDescription((string) $data->description)
                ->setRegion($data->region)
                ->setColor($this->blankToNull($data->color))
                ->setDoors($data->doors)
                ->setSeats($data->seats)
                ->setHorsePower($data->horsePower)
                ->setFiscalHorsePower($data->fiscalHorsePower)
                ->setEngineDisplacement($data->engineDisplacement)
                ->setContactPhone($this->blankToNull($data->contactPhone));
            foreach ($filenames as $filename) {
                $listing->addImage(new ListingImage($filename));
            }

            $sendForReview = $form->get('send')->isClicked();
            if ($sendForReview) {
                $listing->changeStatus(ListingStatus::PENDING, $user);
            }

            try {
                $entityManager->persist($listing);
                $entityManager->flush();
            } catch (\Throwable $error) {
                // Nothing was saved: the files must not stay behind.
                $this->deletePhotos($photoStorage, $filenames);

                throw $error;
            }

            $this->addFlash('success', $translator->trans($sendForReview ? 'flash.listing_sent' : 'flash.listing_saved'));

            return $this->redirectToRoute('account_listings');
        }

        // A form that was submitted and is not valid is shown again with its messages (render() answers 422).
        return $this->renderForm($form, $user);
    }

    #[Route('/compte/annonces/{id}/modifier', name: 'listing_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        int $id,
        Request $request,
        CarListingRepository $listings,
        EntityManagerInterface $entityManager,
        ListingPhotoStorage $photoStorage,
        TranslatorInterface $translator,
    ): Response {
        $listing = $listings->find($id);
        if (!$listing instanceof CarListing) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted(ListingVoter::MANAGE, $listing);

        $status = $listing->getStatus();
        if (!\in_array($status, self::EDITABLE, true)) {
            $this->addFlash('error', $translator->trans('flash.listing_not_editable'));

            return $this->redirectToRoute('account_listings');
        }

        /** @var User $user */
        $user = $this->getUser();
        $data = ListingData::from($listing);
        $form = $this->createForm(ListingType::class, $data, ['listing' => $listing] + $this->buttonLabels($status));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $sendForReview = $form->has('send') && $form->get('send')->isClicked();

            // The photos the seller ticked, among the photos of THIS listing.
            $removed = $listing->getImages()->filter(static fn (ListingImage $image): bool => \in_array($image->getId(), $data->removePhotos, true))->toArray();
            $total = $listing->getImages()->count() - \count($removed) + \count($data->photos);

            // A listing that left the draft state (or is being sent) keeps at least one photo; nobody gets more than ten.
            $photosError = null;
            if ($total > ListingData::MAX_PHOTOS) {
                $photosError = $translator->trans('listing_photos.too_many', ['{{ limit }}' => ListingData::MAX_PHOTOS], 'validators');
            } elseif ($total < 1 && ($sendForReview || ListingStatus::DRAFT !== $status)) {
                $photosError = $translator->trans('listing_photos.required', [], 'validators');
            }
            if (null !== $photosError) {
                $form->get('photos')->addError(new FormError($photosError));

                return $this->renderForm($form, $user, $listing);
            }

            $filenames = [];
            try {
                foreach ($data->photos as $photo) {
                    $filenames[] = $photoStorage->store($photo);
                }
            } catch (\InvalidArgumentException) {
                $this->deletePhotos($photoStorage, $filenames);
                $form->get('photos')->addError(new FormError($translator->trans('listing_photos.unreadable', [], 'validators')));

                return $this->renderForm($form, $user, $listing);
            }

            $data->copyTo($listing);
            $removedFiles = [];
            foreach ($removed as $image) {
                $removedFiles[] = $image->getFilename();
                $listing->removeImage($image);
            }
            foreach ($filenames as $filename) {
                $listing->addImage(new ListingImage($filename));
            }

            if ($sendForReview && \in_array($status, [ListingStatus::DRAFT, ListingStatus::REJECTED], true)) {
                $listing->changeStatus(ListingStatus::PENDING, $user);
                $message = 'flash.listing_sent';
            } elseif (ListingStatus::PUBLISHED === $status) {
                // What the moderators approved is not what is written now: they read it again.
                $listing->changeStatus(ListingStatus::PENDING, $user);
                $message = 'flash.listing_edited_review';
            } else {
                $message = 'flash.listing_edited';
            }

            try {
                $entityManager->flush();
            } catch (\Throwable $error) {
                // Nothing was saved: the new files must not stay behind.
                $this->deletePhotos($photoStorage, $filenames);

                throw $error;
            }
            $this->deletePhotos($photoStorage, $removedFiles);
            $this->addFlash('success', $translator->trans($message));

            return $this->redirectToRoute('account_listings');
        }

        return $this->renderForm($form, $user, $listing);
    }

    #[Route('/compte/annonces/{id}/envoyer', name: 'listing_submit', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function submit(int $id, Request $request, CarListingRepository $listings, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $listing = $this->managedListing($id, $request, $listings);

        if ($listing->getImages()->isEmpty()) {
            $this->addFlash('error', $translator->trans('flash.listing_needs_photo'));
        } elseif (!\in_array($listing->getStatus(), [ListingStatus::DRAFT, ListingStatus::REJECTED], true)) {
            $this->addFlash('error', $translator->trans('flash.listing_action_impossible'));
        } else {
            $listing->changeStatus(ListingStatus::PENDING, $this->currentUser());
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('flash.listing_sent'));
        }

        return $this->redirectToRoute('account_listings');
    }

    #[Route('/compte/annonces/{id}/vendue', name: 'listing_sold', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function sold(int $id, Request $request, CarListingRepository $listings, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $listing = $this->managedListing($id, $request, $listings);

        try {
            $listing->changeStatus(ListingStatus::SOLD, $this->currentUser());
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('flash.listing_sold'));
        } catch (InvalidListingStatusTransitionException) {
            $this->addFlash('error', $translator->trans('flash.listing_action_impossible'));
        }

        return $this->redirectToRoute('account_listings');
    }

    #[Route('/compte/annonces/{id}/supprimer', name: 'listing_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(
        int $id,
        Request $request,
        CarListingRepository $listings,
        EntityManagerInterface $entityManager,
        ListingPhotoStorage $photoStorage,
        TranslatorInterface $translator,
    ): Response {
        $listing = $this->managedListing($id, $request, $listings);

        // Only a draft can be deleted: a listing that was sent keeps its history for the moderators.
        if (ListingStatus::DRAFT !== $listing->getStatus()) {
            $this->addFlash('error', $translator->trans('flash.listing_action_impossible'));

            return $this->redirectToRoute('account_listings');
        }

        $filenames = $listing->getImages()->map(static fn (ListingImage $image): string => $image->getFilename())->toArray();
        $entityManager->remove($listing);
        $entityManager->flush();
        $this->deletePhotos($photoStorage, $filenames);
        $this->addFlash('success', $translator->trans('flash.listing_deleted'));

        return $this->redirectToRoute('account_listings');
    }

    /**
     * The listing of an action button: it must exist, belong to the member, and the request must carry the token
     * of the member's own session (a page of another site cannot press the button for the member).
     */
    private function managedListing(int $id, Request $request, CarListingRepository $listings): CarListing
    {
        $listing = $listings->find($id);
        if (null === $listing) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted(ListingVoter::MANAGE, $listing);

        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        return $listing;
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }

    /**
     * The buttons of the form of an existing listing, by status: what "save" and "send" mean there.
     *
     * @return array{save_label: string, send_label: ?string}
     */
    private function buttonLabels(ListingStatus $status): array
    {
        return match ($status) {
            ListingStatus::DRAFT => ['save_label' => 'publish.save_draft', 'send_label' => 'publish.submit'],
            ListingStatus::REJECTED => ['save_label' => 'publish.save', 'send_label' => 'publish.resubmit'],
            ListingStatus::PUBLISHED => ['save_label' => 'publish.save_review', 'send_label' => null],
            default => ['save_label' => 'publish.save', 'send_label' => null],
        };
    }

    private function renderForm(FormInterface $form, User $user, ?CarListing $listing = null): Response
    {
        $images = [];
        foreach ($listing?->getImages() ?? [] as $image) {
            $images[$image->getId()] = $image;
        }

        return $this->render('sell/form.html.twig', [
            'form' => $form,
            // The listing being edited (null: a new one) and its photos by id.
            'listing' => $listing,
            'images' => $images,
            // Shown, not chosen: a dealer account publishes as a dealer.
            'seller_type' => $user->isDealer() ? SellerType::DEALER : SellerType::PRIVATE,
        ]);
    }

    /**
     * @param list<string> $filenames
     */
    private function deletePhotos(ListingPhotoStorage $photoStorage, array $filenames): void
    {
        foreach ($filenames as $filename) {
            $photoStorage->delete($filename);
        }
    }

    private function blankToNull(?string $value): ?string
    {
        return '' === trim((string) $value) ? null : trim((string) $value);
    }
}
