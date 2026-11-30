<?php
declare(strict_types=1);
// Guard file: directory listing is disabled and this file answers direct hits.

http_response_code(403);
header('Content-Type: text/plain; charset=UTF-8');
echo 'Forbidden';
