<?php
/**
 * Jhang Elite Club — Admin logout.
 */
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

admin_logout();
redirect('/admin/login.php');
