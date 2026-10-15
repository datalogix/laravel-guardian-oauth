<?php

return [

    /**
     * 📋 Identities Table.
     *
     * The providers linked to each user, on the `guardian.database_connection`.
     * Don't rename it after migrating: the rollback reads this name.
     */
    'table' => 'oauth_identities',

];
