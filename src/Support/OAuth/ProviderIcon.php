<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

class ProviderIcon
{
    public const ICONS = [
        'google' => 'logos:google-icon',
        'github' => 'logos:github-icon',
        'gitlab' => 'logos:gitlab',
        'facebook' => 'logos:facebook',
        'apple' => 'simple-icons:apple',
        'microsoft' => 'logos:microsoft-icon',
        'discord' => 'logos:discord-icon',
        'linkedin' => 'logos:linkedin-icon',
        'linkedin-openid' => 'logos:linkedin-icon',
        'bitbucket' => 'logos:bitbucket',
        'slack' => 'logos:slack-icon',
        'slack-openid' => 'logos:slack-icon',
        'twitter' => 'simple-icons:x',
        'twitter-oauth-2' => 'simple-icons:x',
        'x' => 'simple-icons:x',
    ];

    public static function of(string $provider): string
    {
        return static::ICONS[$provider] ?? 'ph:key';
    }
}
