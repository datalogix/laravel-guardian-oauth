<?php

namespace Datalogix\GuardianOAuth\Tests\Unit;

use Datalogix\Guardian\Testing\Concerns\ChecksPageTranslations;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    use ChecksPageTranslations;

    protected static function packagePath(): string
    {
        return dirname(__DIR__, 2);
    }

    protected static function knownPageLines(): array
    {
        return ['Unlink your :provider account?'];
    }

    protected static function knownViewLines(): array
    {
        return ['Unlink your :provider account?', 'Complete registration'];
    }

    protected static function knownPhpLines(): array
    {
        return ['Registered with :provider', 'A login method was added to your account'];
    }
}
