<?php

namespace Datalogix\GuardianOAuth\Enums;

use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Enums\Concerns\HasSecurityEventDefaults;

enum OAuthAccountEvent: string implements SecurityEventType
{
    use HasSecurityEventDefaults;

    case OAuthLinked = 'oauth_linked';

    case OAuthUnlinked = 'oauth_unlinked';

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
            self::OAuthLinked => __('A login method was added to your account'),
            self::OAuthUnlinked => __('A login method was removed from your account'),
        };
    }

    public function lines(array $details = []): array
    {
        return match ($this) {
            self::OAuthLinked => [__('Your :provider account can now be used to log in to your account.', $details)],
            self::OAuthUnlinked => [__('Your :provider account can no longer be used to log in to your account.', $details)],
        };
    }

    public function isRecoverableByPasswordReset(): bool
    {
        return true;
    }
}
