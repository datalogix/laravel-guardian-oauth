<?php

return [

    /**
     * 📋 Tables.
     *
     * The tables of the plugin, on the `guardian.database_connection`: `identities` keeps the providers
     * linked to each user. Don't rename them after migrating: the rollback reads these names.
     */
    'tables' => [
        'identities' => 'guardian_oauth_identities',
    ],

];
