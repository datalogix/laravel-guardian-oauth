<?php

namespace Datalogix\GuardianOAuth\Enums;

use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Fortress;

enum OAuthAccountEvent: string implements SecurityEventType
{
    case OAuthLinked = 'oauth_linked';

    case OAuthUnlinked = 'oauth_unlinked';

    public function isKeptByDefault(): bool
    {
        return true;
    }

    public function isFailure(): bool
    {
        return false;
    }

    public function describe(array $details = []): string
    {
        return $this->label().' ('.($details['provider'] ?? '').')';
    }

    public function isSecurityEvent(): bool
    {
        return true;
    }

    public function label(): string
    {
        return match ($this) {
            self::OAuthLinked => __('A sign-in method was added to your account'),
            self::OAuthUnlinked => __('A sign-in method was removed from your account'),
        };
    }

    public function lines(array $details = []): array
    {
        return match ($this) {
            self::OAuthLinked => [__('Your :provider account can now be used to sign in to your account.', $details)],
            self::OAuthUnlinked => [__('Your :provider account can no longer be used to sign in to your account.', $details)],
        };
    }

    public function isSentByDefault(): bool
    {
        return true;
    }

    public function isCausedByTheApplication(): bool
    {
        return false;
    }

    public function isUndoneByResettingThePassword(): bool
    {
        return true;
    }

    public function action(array $details, Fortress $fortress): ?array
    {
        return null;
    }
}
