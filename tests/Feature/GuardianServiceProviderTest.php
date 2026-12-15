<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

test('the oauth migration is not loaded without the plugin', function () {
    $paths = implode('|', $this->loadedMigrations());

    expect($paths)->not->toContain('create_oauth_identities_table');
});
