<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The listings a visitor chose to compare (three at most). Kept in the session: no account is needed.
 * Only ids are kept; the listings themselves are read from the database when the page is shown, so a listing
 * that was sold or suspended in the meantime is simply not shown any more.
 */
class CompareList
{
    /** The comparison table has room for three vehicles. */
    public const MAX = 3;

    private const SESSION_KEY = 'compare';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /**
     * @return list<int> the ids, in the order the visitor added them
     */
    public function ids(): array
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || !$request->hasSession()) {
            return [];
        }

        // A visitor who never compared anything has no session: do not start one just to find out.
        $session = $request->getSession();
        if (!$session->isStarted() && !$request->hasPreviousSession()) {
            return [];
        }

        $ids = $session->get(self::SESSION_KEY, []);

        return \is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0))) : [];
    }

    public function has(int $id): bool
    {
        return \in_array($id, $this->ids(), true);
    }

    /**
     * @return bool false when the list is full (the listing is not added)
     */
    public function add(int $id): bool
    {
        $ids = $this->ids();
        if (\in_array($id, $ids, true)) {
            return true;
        }
        if (\count($ids) >= self::MAX) {
            return false;
        }

        $this->save([...$ids, $id]);

        return true;
    }

    public function remove(int $id): void
    {
        $this->save(array_values(array_filter($this->ids(), static fn (int $other): bool => $other !== $id)));
    }

    /**
     * @param list<int> $ids
     */
    private function save(array $ids): void
    {
        $this->requestStack->getSession()->set(self::SESSION_KEY, $ids);
    }
}
