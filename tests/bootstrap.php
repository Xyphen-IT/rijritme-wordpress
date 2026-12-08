<?php

require __DIR__.'/../vendor/autoload.php';

define('ABSPATH', __DIR__.'/');
define('RIJRITME_VERSION', '0.1.0-test');
define('RIJRITME_FILE', dirname(__DIR__).'/rijritme.php');
define('HOUR_IN_SECONDS', 3600);

if (! class_exists('WP_Error')) {
    class WP_Error
    {
        private $message;

        public function __construct(string $code = '', string $message = '')
        {
            $this->message = $message;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }
    }
}
