<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Support;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Fixtures\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/**
 * An application that adds a morph map after Guardian kept rows under the class name.
 */
class MorphTypesTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()];
    }

    protected function tearDown(): void
    {
        Relation::morphMap([], merge: false);

        parent::tearDown();
    }

    protected function aliasTheUser(): void
    {
        Relation::morphMap(['user' => User::class]);
    }

    public function test_new_rows_keep_the_morph_alias(): void
    {
        $this->aliasTheUser();
        $user = $this->createUser();

        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

        $this->assertSame('user', DB::table('oauth_identities')->value('authenticatable_type'));
    }

    public function test_rows_kept_under_the_class_name_still_count(): void
    {
        $user = $this->createUser();
        $fortress = Guardian::getCurrentOrDefaultFortress();
        app(OAuthIdentities::class)->link($fortress, $user, 'github', 'gh-1');

        $this->aliasTheUser();

        $this->assertSame((string) $user->getKey(), (string) app(OAuthIdentities::class)->findAuthenticatableId($fortress, 'github', 'gh-1', User::class));
    }

    public function test_linking_again_moves_an_identity_to_the_morph_alias(): void
    {
        $user = $this->createUser();
        $fortress = Guardian::getCurrentOrDefaultFortress();
        app(OAuthIdentities::class)->link($fortress, $user, 'github', 'gh-1');

        $this->aliasTheUser();
        app(OAuthIdentities::class)->link($fortress, $user, 'github', 'gh-1', 'new@github.test');

        $this->assertSame(1, DB::table('oauth_identities')->count());
        $this->assertSame('user', DB::table('oauth_identities')->value('authenticatable_type'));
        $this->assertSame('new@github.test', DB::table('oauth_identities')->value('email'));
    }

    public function test_an_identity_of_a_deleted_user_under_the_alias_is_released(): void
    {
        $this->aliasTheUser();
        $gone = $this->createUser();
        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $gone, 'github', 'gh-1');
        $gone->delete();

        $user = $this->createUser();
        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

        $this->assertSame((string) $user->getKey(), (string) DB::table('oauth_identities')->value('authenticatable_id'));
    }
}
