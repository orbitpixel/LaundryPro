<?php
declare(strict_types=1);

// Convenience entry point for XAMPP installations inside htdocs.
// Keep application execution and session cookies scoped to public/.
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

header('Cache-Control: no-store');
header('Location: public/index.php', true, 302);
exit;
