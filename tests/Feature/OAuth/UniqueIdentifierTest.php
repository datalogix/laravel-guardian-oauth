<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Enums\Identifier;
use Datalogix\Guardian\Testing\Fixtures\SoftDeletingUser;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Support\OAuth\UniqueIdentifier;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

test('unique compares the value as it is kept', function (Identifier $key, mixed $value, bool $fails) {
    $this->createUser(['email' => 'taken@example.com', 'username' => 'taken']);

    $validator = Validator::make(['login' => $value], ['login' => [new UniqueIdentifier($key, User::class)]]);

    expect($validator->fails())->toBe($fails);
})->with([
    'a taken e-mail with capitals and spaces' => [Identifier::Email, '  Taken@Example.com ', true],
    'a free e-mail' => [Identifier::Email, 'free@example.com', false],
    'a taken username in capitals' => [Identifier::Username, 'TAKEN', true],
    // Left to the "string" rule of rules(), which reports it.
    'not a string' => [Identifier::Email, ['taken@example.com'], false],
]);

test('unique counts a soft deleted user', function () {
    Schema::table('users', fn ($table) => $table->softDeletes());
    SoftDeletingUser::create(['name' => 'Old', 'email' => 'taken@example.com', 'password' => 'x'])->delete();

    $validator = Validator::make(['login' => 'taken@example.com'], ['login' => [new UniqueIdentifier(Identifier::Email, SoftDeletingUser::class)]]);

    expect($validator->fails())->toBeTrue();
});

test('unique fails with the message of the unique rule', function () {
    $this->createUser(['email' => 'taken@example.com']);

    $validator = Validator::make(['login' => 'taken@example.com'], ['login' => [new UniqueIdentifier(Identifier::Email, User::class)]]);

    expect($validator->errors()->get('login'))->toBe([__('validation.unique', ['attribute' => 'login'])]);
});
