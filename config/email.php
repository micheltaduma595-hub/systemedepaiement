<?php
// Configuration Email
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_USERNAME', 'micheltaduma595@gmail.com');
define('MAIL_PASSWORD', getenv('MAIL_PASSWORD') !== false ? getenv('MAIL_PASSWORD') : '');
define('MAIL_ENCRYPTION', 'tls');
define('MAIL_FROM_ADDRESS', 'micheltaduma595@gmail.com');
define('MAIL_FROM_NAME', SCHOOL_NAME);