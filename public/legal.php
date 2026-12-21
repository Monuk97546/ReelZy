<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$slug = isset($_GET['page']) && is_string($_GET['page']) ? trim($_GET['page']) : 'about';
(new \ReelZy\Controllers\PublicController())->legal($slug);
