<?php

namespace App\Util;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Affichage des critiques : grille (cartes) ou liste (lignes compactes).
 * Le choix arrive par « ?view= » et il est retenu dans un cookie, séparément pour l'accueil et pour les profils.
 */
final class ReviewView
{
    public const GRID = 'grid';
    public const LIST = 'list';

    private const MODES = [self::GRID, self::LIST];

    /** Mode demandé dans l'adresse, sinon dernier choix retenu, sinon mode par défaut de la page. */
    public static function resolve(Request $request, string $page, string $default): string
    {
        return self::requested($request)
            ?? self::valid($request->cookies->all()[self::cookieName($page)] ?? null)
            ?? $default;
    }

    /** Retient le mode sur l'appareil pendant un an, seulement si l'utilisateur vient de le choisir. */
    public static function remember(Request $request, Response $response, string $page): Response
    {
        $mode = self::requested($request);
        if ($mode !== null) {
            $response->headers->setCookie(
                Cookie::create(self::cookieName($page), $mode, new \DateTimeImmutable('+1 year'))
                    ->withSecure($request->isSecure()),
            );
        }

        return $response;
    }

    private static function requested(Request $request): ?string
    {
        return self::valid($request->query->all()['view'] ?? null);
    }

    private static function valid(mixed $mode): ?string
    {
        return is_string($mode) && in_array($mode, self::MODES, true) ? $mode : null;
    }

    private static function cookieName(string $page): string
    {
        return 'view_' . $page;
    }
}
