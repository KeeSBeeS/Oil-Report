<?php
declare(strict_types=1);

/**
 * Front controller for a development checkout, where app/ sits next to this
 * folder. This is the ONLY PHP file inside public_html.
 *
 * On the server the web folder's index.php is the front door written by the
 * setup file (installer/stubs/index.php.stub) instead, which starts
 * app/http.php of whichever release is current.
 */

require dirname(__DIR__) . '/app/http.php';
