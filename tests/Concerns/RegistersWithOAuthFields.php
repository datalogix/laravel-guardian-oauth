<?php

namespace Datalogix\GuardianOAuth\Tests\Concerns;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Database\Eloquent\Model;

/**
 * The fields of `registrationField()` on a fortress that registers users with GitHub. Needs MocksSocialite.
 */
trait RegistersWithOAuthFields
{
    /**
     * The acceptances the terms field saved.
     *
     * @var array<int, array{user: string, value: mixed}>
     */
    public array $accepted = [];

    /**
     * Public, as the defineEnvironment() of a Pest file calls it without the scope of the class.
     */
    public function withRegistrationFields(Fortress $fortress): Fortress
    {
        return $fortress
            ->emailVerification(isRequired: false)
            ->registrationField('terms', ['accepted'], save: function (Model $user, mixed $value) {
                $this->accepted[] = ['user' => $user->email, 'value' => $value];
            })
            // Kept as an attribute of the user.
            ->registrationField('cnpj', ['nullable', 'string', 'max:20'])
            ->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true));
    }

    protected function loginWithGitHubAskingFields(): PostAuthenticationFlowResult
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-fields', 'email' => 'fields@example.com', 'nickname' => 'fielder', 'email_verified' => true]);

        return app(OAuthCallback::class)('github');
    }
}
