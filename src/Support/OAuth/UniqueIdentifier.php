<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Closure;
use Datalogix\Guardian\Contracts\IdentifierType;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * Refuses an identifier another user has, a soft deleted one too, compared as the identifier keeps it (normalized).
 * Next to the `string` rule, as in `$identifier->rules()`: this one lets any other value through.
 */
class UniqueIdentifier implements ValidationRule
{
    /**
     * @param  class-string<Model>  $modelClass
     */
    public function __construct(
        protected IdentifierType $identifier,
        protected string $modelClass,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && UserAttributes::isTaken($this->modelClass, $this->identifier->value, $this->identifier->normalize($value))) {
            $fail('validation.unique')->translate();
        }
    }
}
