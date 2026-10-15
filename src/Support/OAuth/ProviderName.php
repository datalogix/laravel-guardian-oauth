<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Illuminate\Support\Str;

/**
 * How each provider writes its own name: `Str::headline()` would give "Github" or "Linkedin".
 * The same names as tallkit's buttons.
 */
class ProviderName
{
    public const NAMES = [
        'github' => 'GitHub',
        'gitlab' => 'GitLab',
        'linkedin' => 'LinkedIn',
        'linkedin-openid' => 'LinkedIn',
        'twitter' => 'X',
        'twitter-oauth-2' => 'X',
        'x' => 'X',
        'bitbucket' => 'Bitbucket',
        'facebook' => 'Facebook',
        'google' => 'Google',
        'apple' => 'Apple',
        'microsoft' => 'Microsoft',
        'discord' => 'Discord',
        'slack' => 'Slack',
        'slack-openid' => 'Slack',
    ];

    public static function of(string $provider): string
    {
        return static::NAMES[$provider] ?? Str::headline($provider);
    }
}
