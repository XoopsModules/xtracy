<?php declare(strict_types=1);
/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    Michael Beck (mambax7@gmail.com)
 * @author    Richard Griffith <richard@geekwright.com> (xWhoops, from which this
 *            admin scaffolding is derived)
 */
define('_MA_XTRACY_PERMISSION_FORM', 'xTracy Usage Permissions');
define('_MA_XTRACY_PERMISSION_GROUPS', 'Select groups that may use xTracy');
define('_MA_XTRACY_FORM_SUBMIT', 'Save');
define('_MA_XTRACY_FORM_PROCESSED', 'Permissions updated.');
define('_MA_XTRACY_PERMISSION_SAVE_FAILED', 'The permissions could not be saved. Please try again.');

// Check list on the start page
define('_MA_XTRACY_ACTIVE', 'Tracy %s is active. Errors are shown on its page, for you only.');
define('_MA_XTRACY_TODO', 'Tracy is not active yet. What is still to do:');
define('_MA_XTRACY_INACTIVE', 'Everything is set up, but Tracy is not active. XOOPS says:');
define('_MA_XTRACY_DONE', 'Done');
define('_MA_XTRACY_OPEN', 'To do');
define('_MA_XTRACY_STEP_LIBRARY', 'The Tracy library is installed');
define('_MA_XTRACY_STEP_LIBRARY_FIX', 'Add it to the libraries of XOOPS with Composer, on the computer with your site.');
define('_MA_XTRACY_LIBRARY_COPY', 'Copy the list of the XOOPS libraries:');
define('_MA_XTRACY_LIBRARY_OUTDATED', 'Your composer.json or composer.lock does not fit the installed libraries of XOOPS, for example because it is older. Composer would exchange the libraries. Put the old files aside and copy the present ones:');
define('_MA_XTRACY_LIBRARY_STALE', 'Before you run Composer in %s again: composer.json or composer.lock there does not fit the installed libraries of XOOPS, for example after an update of XOOPS. Put both files aside, copy composer.dist.json and composer.dist.lock again, and add Tracy.');
define('_MA_XTRACY_LIBRARY_LINE', 'Open composer.json in this folder and add this line directly below "require": {');
define('_MA_XTRACY_LIBRARY_RUN', 'Run Composer:');
define('_MA_XTRACY_LIBRARY_WARNING', 'Do not use "composer require" in this folder without composer.json. It would delete all libraries of XOOPS.');
define('_MA_XTRACY_LIBRARY_AGAIN', 'After each update of XOOPS, open this page again and do the steps that it shows.');
define('_MA_XTRACY_LIBRARY_NO_LIST', 'The file composer.dist.json of XOOPS is missing beside the folder vendor. Copy it from the XOOPS package first. Do not run Composer without it.');
define('_MA_XTRACY_STEP_OWNER', 'This module is responsible for the error page');
define('_MA_XTRACY_STEP_OWNER_FIX', 'At the moment it is "%s". Deactivate that module and update this one, or name xtracy in debug.php under error_screen.');
define('_MA_XTRACY_STEP_PERMISSION', 'You have the permission to see it');
define('_MA_XTRACY_STEP_PERMISSION_FIX', 'Select your group under Permissions.');
define('_MA_XTRACY_STEP_CONFIG', 'Debugging is switched on in debug.php');
define('_MA_XTRACY_STEP_CONFIG_FIX', 'In the folder %s, copy debug.dist.php to debug.php. It must contain the line \'enabled\' => true. This works only on the server, because the error page shows code and settings. Delete debug.php before the site goes live.');
