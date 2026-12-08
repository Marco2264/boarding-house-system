<?php
// Copy to config/private/hosting.php on the host, then fill in the host's values.
return [
    'DB_HOST'=>'localhost',
    'DB_PORT'=>3306,
    'DB_NAME'=>'your_database',
    'DB_USER'=>'your_database_user',
    'DB_PASSWORD'=>'replace-on-host',
    'APP_BASE'=>'', // Domain root; use /folder for a subfolder installation.
];
