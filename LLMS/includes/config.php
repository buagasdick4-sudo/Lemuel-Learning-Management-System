<?php
declare(strict_types=1);

return [
    'db_host' => getenv('LLMS_DB_HOST') ?: '127.0.0.1',
    'db_name' => getenv('LLMS_DB_NAME') ?: 'llms_db',
    'db_user' => getenv('LLMS_DB_USER') ?: 'root',
    'db_password' => getenv('LLMS_DB_PASSWORD') ?: '',
    'app_name' => 'Lemuel Learning Management System',
];
