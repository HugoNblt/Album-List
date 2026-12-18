<?php

namespace App\Util;

use App\Entity\Review;

/**
 * Position dans le fil des critiques (« Voir plus de critiques ») : date et identifiant de la dernière critique affichée.
 * Contrairement à un numéro de page, rien n'est répété ni sauté si une critique est publiée ou supprimée entre deux chargements.
 */
final class FeedCursor
{
    private const DATE_FORMAT = 'YmdHis';

    private function __construct(
        public readonly \DateTimeImmutable $createdAt,
        public readonly int $id,
    ) {
    }

    /** Valeur à mettre dans l'adresse (« 20261219143000-42 »). */
    public static function after(Review $review): string
    {
        return $review->getCreatedAt()?->format(self::DATE_FORMAT) . '-' . $review->getId();
    }

    /** Null si la valeur est absente ou invalide : le fil reprend alors au début. */
    public static function parse(mixed $value): ?self
    {
        if (!is_string($value) || !preg_match('/^(\d{14})-(\d{1,10})$/', $value, $parts)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $parts[1]);

        return $date && $date->format(self::DATE_FORMAT) === $parts[1] ? new self($date, (int) $parts[2]) : null;
    }
}
