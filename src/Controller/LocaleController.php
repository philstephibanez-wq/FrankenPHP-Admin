<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Changement de langue de l'interface (stocké en session, `_locale`).
 */
final readonly class LocaleController
{
    /**
     * @param list<string> $enabledLocales
     */
    public function __construct(
        private array $enabledLocales,
    ) {
    }

    #[Route('/locale/{locale}', name: 'app_set_locale', methods: ['POST'])]
    public function setLocale(string $locale, Request $request): Response
    {
        $locale = str_replace('-', '_', $locale);
        if (!in_array($locale, $this->enabledLocales, true)) {
            $locale = (string) ($request->getSession()->get('_locale', 'fr_FR'));
        }
        $request->getSession()->set('_locale', $locale);
        $request->setLocale($locale);

        $target = (string) $request->request->get('redirect', '');
        if ($target === '' || !str_starts_with($target, '/') || str_starts_with($target, '//')) {
            $target = (string) $request->headers->get('referer', '/');
            if (!str_starts_with($target, '/')) {
                $target = '/';
            }
        }

        return new RedirectResponse($target);
    }
}
