<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Enregistre et supprime les photos des annonces.
 *
 * L'image est validée par le formulaire, puis déplacée dans le dossier public
 * avec un nom aléatoire. Son format et ses métadonnées d'origine, comme EXIF/GPS,
 * sont conservés.
 */
final class ListingPhotoStorage
{
    /**
     * Reçoit le dossier où les photos doivent être enregistrées.
     * Symfony fournit sa valeur depuis le paramètre app.listing_photos_dir.
     */
    public function __construct(
        #[Autowire('%app.listing_photos_dir%')]
        private readonly string $directory,
    ) {
    }

    /**
     * Déplace la photo envoyée dans le dossier des annonces.
     *
     * L'extension est devinée à partir du type réel du fichier, et non de son
     * nom d'origine. Le nouveau nom aléatoire évite de réutiliser un nom fourni
     * par l'utilisateur.
     *
     * @return string|null Le nom à enregistrer dans ListingImage, ou null si le
     *                     type du fichier ne permet pas de trouver une extension.
     */
    public function store(UploadedFile $photo): ?string
    {
        // Déduire l'extension du contenu du fichier (par exemple « jpeg » ou « png »).
        $extension = $photo->guessExtension();
        if (null === $extension) {
            return null;
        }

        // Créer le dossier et ses éventuels dossiers parents s'ils n'existent pas.
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Impossible de créer le dossier des photos.');
        }

        // Générer un nouveau nom, puis demander à Symfony de déplacer le fichier temporaire.
        $filename = bin2hex(random_bytes(16)).'.'.$extension;
        $photo->move($this->directory, $filename);

        // Seul le nom est gardé en base ; le dossier est défini par la configuration.
        return $filename;
    }

    /**
     * Supprime une photo déjà enregistrée.
     *
     * Ignore les noms contenant un chemin afin de ne pas supprimer un fichier
     * situé en dehors du dossier des photos.
     */
    public function delete(string $filename): void
    {
        if (basename($filename) !== $filename) {
            return;
        }

        $path = $this->directory.'/'.$filename;
        if (is_file($path)) {
            /*supprime le fichier photo*/
            unlink($path);
        }
    }
}
