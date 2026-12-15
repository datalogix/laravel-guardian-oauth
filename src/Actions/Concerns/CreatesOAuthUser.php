<?php

namespace Datalogix\GuardianOAuth\Actions\Concerns;

use Closure;
use Datalogix\Guardian\Actions\Concerns\CreatesAuthenticatableUser;
use Datalogix\Guardian\Actions\Concerns\MarksEmailVerified;
use Datalogix\Guardian\Contracts\IdentifierType;
use Datalogix\Guardian\Enums\Identifier;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\UniqueIdentifier;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * A user registering with a provider: like the registration of Guardian, with the fields of `registrationField()`.
 */
trait CreatesOAuthUser
{
    use CreatesAuthenticatableUser;
    use MarksEmailVerified;

    /**
     * The identity is linked, and the fields saved, with the user: one created without its identity
     * could never log in with the provider.
     *
     * @param  array<string, mixed>  $fields  Those of `registrationField()`, by name.
     * @param  Closure(Model&Authenticatable): void  $linkIdentity
     * @param  array<string, mixed>  $userAttributes  Those of `userAttributesUsing`.
     * @return Model&Authenticatable
     */
    protected function createOAuthUser(string $provider, ?string $name, string $email, ?string $identifier, array $fields, Closure $linkIdentity, array $userAttributes = []): Model
    {
        $modelClass = Guardian::getUserModelClass();
        $identifierType = Guardian::getIdentifierType();
        $registrationFields = Guardian::getRegistrationFields();
        $email = Identifier::Email->normalize($email);

        $attributes = [
            'name' => $name ?: OAuthPlugin::get()->getOAuthProviderLabel($provider).' User',
            'email' => $email,
            UserAttributes::passwordColumn($modelClass) => Hash::make(Str::random(64)),
        ];

        if ($identifierType !== Identifier::Email) {
            $attributes[$identifierType->value] = $identifierType->normalize($identifier);
        }

        // Chosen by the application, like those of the fields, so not limited by `$fillable`. Besides the name,
        // it can't change what logging in relies on: the e-mail, the identifier, the password and its verification.
        $guardianAttributes = Arr::except($userAttributes, [...array_keys(Arr::except($attributes, 'name')), 'email_verified_at']);

        // The provider verified the e-mail.
        if ($this->hasEmailVerifiedColumn($modelClass)) {
            $guardianAttributes['email_verified_at'] = now();
        }

        $saving = [];

        foreach (array_intersect_key($fields, $registrationFields) as $field => $value) {
            if ($registrationFields[$field]['save'] === null) {
                $guardianAttributes[$field] = $value;
            } else {
                $saving[$field] = $value;
            }
        }

        return $this->createAuthenticatableUser(
            $modelClass,
            $attributes,
            OAuthException::cannotAccess(...),
            // Registered meanwhile with the e-mail of the provider: said as such.
            fn (): OAuthException => $modelClass::query()->where('email', $email)->exists()
                ? OAuthException::emailAlreadyExists()
                : OAuthException::unableToAuthenticate(),
            OAuthException::unableToAuthenticate(...),
            guardianAttributes: $guardianAttributes,
            saved: function (Model $user) use ($linkIdentity, $saving, $registrationFields): void {
                $linkIdentity($user);

                foreach ($saving as $field => $value) {
                    $registrationFields[$field]['save']($user, $value, Guardian::getCurrentOrDefaultFortress());
                }
            },
        );
    }

    /**
     * Whether the identifier of the user is to be typed, for one no provider gives, or one none of the
     * identifiers made up is valid for.
     */
    protected function asksIdentifier(?string $generatedIdentifier): bool
    {
        return Guardian::getIdentifierType() !== Identifier::Email && $generatedIdentifier === null;
    }

    /**
     * Made from the nickname, name or e-mail given by the provider, as the identifier keeps it: only a value
     * its rules accept and no other user has, otherwise null.
     */
    protected function generateIdentifier(string $provider, string $providerUserId, ?string $nickname, ?string $name, ?string $email): ?string
    {
        $identifierType = Guardian::getIdentifierType();

        if ($identifierType === Identifier::Email || ! $identifierType->canBeGenerated()) {
            return null;
        }

        $base = Str::lower((string) ($nickname ?: $name ?: Str::before((string) $email, '@')));
        // ASCII letters and numbers only: Identifier::Username's `alpha_num` accepts them on logging in.
        $base = preg_replace('/[^a-z0-9]/', '', $base) ?: preg_replace('/[^a-z0-9]/', '', Str::lower($provider));
        $base = Str::limit($base, 16, '');

        $candidates = (function () use ($base, $providerUserId) {
            yield $base.Str::lower(substr(sha1($providerUserId), 0, 6));

            for ($attempt = 0; $attempt < 5; $attempt++) {
                yield $base.Str::lower(Str::random(6));
            }

            yield 'user'.Str::lower(Str::random(16));
        })();

        foreach ($candidates as $candidate) {
            if (($identifier = $this->acceptedIdentifier($identifierType, Str::limit($candidate, 20, ''))) !== null) {
                return $identifier;
            }
        }

        return null;
    }

    /**
     * What logging in accepts: checked as kept, after `normalize()`.
     */
    protected function acceptedIdentifier(IdentifierType $identifierType, string $candidate): ?string
    {
        $identifier = $identifierType->normalize($candidate);

        $validator = Validator::make(
            ['identifier' => $identifier],
            ['identifier' => [...$identifierType->rules(), new UniqueIdentifier($identifierType, Guardian::getUserModelClass())]],
        );

        return $validator->passes() && is_string($identifier) ? $identifier : null;
    }
}
