<?php
// The database this run asks was copied from one that has every table already: nothing is migrated again.
require getcwd().'/vendor/autoload.php';
Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = true;
