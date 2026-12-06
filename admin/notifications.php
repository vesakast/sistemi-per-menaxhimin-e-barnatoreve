<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';

// The bell is a read-only notification feed; this endpoint only redirects old links.
redirect($current_role === 'kurier' ? '/admin/shitjet.php' : '/admin/dashboard.php');
