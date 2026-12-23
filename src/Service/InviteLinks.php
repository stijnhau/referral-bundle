<?php

declare(strict_types=1);

namespace Stijnhau\ReferralBundle\Service;

use Stijnhau\ReferralBundle\Model\ReferralUserInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The link a player shares, and remembering who invited a visitor until they
 * sign up. The code waits in the session rather than in the form, so it
 * survives a failed attempt and a sign-up through Google.
 */
final readonly class InviteLinks
{
    public const string PARAMETER = 'ref';
    public const string SESSION_KEY = 'referral_code';

    public function __construct(
        private Referrals $referrals,
        private UrlGeneratorInterface $urls,
        private string $registerRoute,
    ) {
    }

    /** The absolute link $user can share. */
    public function urlFor(ReferralUserInterface $user): string
    {
        return $this->urls->generate($this->registerRoute, [self::PARAMETER => $this->referrals->codeFor($user)], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** Call it on the page the link opens. */
    public function remember(Request $request): void
    {
        $code = $request->query->all()[self::PARAMETER] ?? null;
        if (\is_string($code) && '' !== $code) {
            // Codes are shorter; this only keeps junk out of the session.
            $request->getSession()->set(self::SESSION_KEY, mb_substr($code, 0, 32));
        }
    }

    /** Who invited this visitor, to say so on the form. */
    public function referrer(Request $request): ?ReferralUserInterface
    {
        return $this->referrals->referrerFor($this->code($request));
    }

    /**
     * Links a new, saved account to who invited them, if anyone. Call it
     * wherever an account is created.
     */
    public function claim(ReferralUserInterface $newPlayer, Request $request): ?ReferralUserInterface
    {
        $code = $this->code($request);
        if (null === $code) {
            return null;
        }
        $request->getSession()->remove(self::SESSION_KEY);

        return $this->referrals->attach($newPlayer, $code, $request->getClientIp());
    }

    private function code(Request $request): ?string
    {
        $code = $request->hasSession() ? $request->getSession()->get(self::SESSION_KEY) : null;

        return \is_string($code) ? $code : null;
    }
}
