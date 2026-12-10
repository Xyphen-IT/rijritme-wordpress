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

if (! class_exists('WP_REST_Response')) {
    class WP_REST_Response
    {
        public $data;

        public $status;

        public $headers = [];

        public function __construct($data = null, int $status = 200)
        {
            $this->data = $data;
            $this->status = $status;
        }

        public function header(string $name, string $value): void
        {
            $this->headers[$name] = $value;
        }
    }
}

if (! class_exists('WP_REST_Request')) {
    class WP_REST_Request
    {
        private $params;

        public function __construct(array $params = [])
        {
            $this->params = $params;
        }

        public function get_params(): array
        {
            return $this->params;
        }
    }
}
