# Referral bundle

Players share an invite link, whoever signs up through it is linked to them, and both get a reward. Once.

The bundle makes the codes and links, remembers who invited a visitor until they sign up, and keeps the rules. Your game says when a referral pays, pays it and tells the players, in its own currency and words. It has no pages.

- **Survives the sign-up**: the code waits in the session, through a failed attempt or a detour to Google.
- **Paid once**: the payment is recorded in the transaction that makes it, with both players locked.
- **Against farming**: pay for playing instead of for signing up, refuse a sign-up (same IP address), limit sign-ups per IP address, and limit how many referrals a player earns from.

Needs PHP 8.4, Symfony 8.1 and Doctrine ORM 3.8.

## Install

```sh
composer require stijnhau/referral-bundle
```

```php
// config/bundles.php
Stijnhau\ReferralBundle\StijnhauReferralBundle::class => ['all' => true],
```

```yaml
# config/packages/stijnhau_referral.yaml
stijnhau_referral:
    user_class: App\Entity\User
    game: App\Referral\ReferralGame
    # register_route: app_register  # the page an invite link opens
    # max_rewarded: 20              # referrals a player earns from, ever; default no limit
    # limiter: referral             # a framework.rate_limiter name: referred sign-ups per IP address
    # accept_ids: true              # ?ref= also takes a user id, for links from before the codes
```

The user entity implements `ReferralUserInterface`; `ReferralTrait` adds the three columns it needs (`referral_code`, `referred_by_id`, `referral_rewarded_at`). Then create a migration. The bundle ships none.

## Your side

Implement `ReferralGameInterface`:

| Method | |
|---|---|
| `canInvite()` | Whether someone's link works: not deleted. |
| `mayRefer()` | False for a sign-up that must not count: the same IP address. |
| `isDue()` | Whether the new player has done what you pay for. |
| `canEarn()` | False when the referrer gets nothing for this one. |
| `rewarded()` | Pay both, and tell them. |

`rewarded()` runs inside the transaction that records the payment. Both players were just re-read under a lock, so add to their balance as it is. It also gets how many referrals the referrer has now, for a bonus at the fifth or tenth.

## Use

```php
// The page the link opens.
$inviteLinks->remember($request);
$inviteLinks->referrer($request);        // "Vera invited you", or null

// Wherever an account is created, once it's saved. Also after Google sign-in.
$inviteLinks->claim($user, $request);

// When a new player may have got there, or for all of $referrals->pending() in a job.
$referrals->reward($user);

// The player's own page.
$inviteLinks->urlFor($user);
$referrals->of($user);                   // who they brought in, newest first
$referrals->countRewarded($user);
```

A sign-up that doesn't count is simply not linked, and `claim()` returns null. Don't tell the player: it would only teach someone farming their own invites what to change.

To pay at sign-up, return true from `isDue()` and call `reward()` right after `claim()`. Use a `limiter` then.

`reward()` and the first `urlFor()` re-read the user, so flush your own changes before.

## Development

```sh
composer install
vendor/bin/phpunit
```
