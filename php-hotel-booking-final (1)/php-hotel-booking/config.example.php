<?php
/**
 * Grandview House — Local / Hosting Database Credentials Template
 *
 * For InfinityFree hosting:
 *   1. Copy this file and rename the copy to:  config.local.php
 *   2. Fill in the MySQL details from your InfinityFree Control Panel (MySQL Databases)
 *   3. DO NOT push config.local.php to GitHub (it is already listed in .gitignore)
 */

return [
    'host' => 'sqlXXX.infinityfree.com', // Replace with your InfinityFree MySQL Hostname
    'user' => 'if0_XXXXXXXX',            // Replace with your InfinityFree MySQL Username
    'pass' => '',                        // Paste your hosting DB password ONLY in config.local.php
    'name' => 'if0_XXXXXXXX_hotel',      // Replace with your InfinityFree MySQL Database Name
    'port' => 3306,                      // InfinityFree standard MySQL port
];
