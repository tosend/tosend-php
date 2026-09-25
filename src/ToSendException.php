<?php

/**
 * ToSend PHP SDK — exception thrown by both clients.
 *
 * In its own file so Composer's PSR-4 autoloader can find it. It used to live
 * inside Api.php, which meant code using only AdminApi hit "class not found"
 * on its first error instead of a catchable exception.
 *
 * @license MIT
 */

namespace ToSend;

class ToSendException extends \Exception
{
    private array $errors;

    public function __construct(string $message, int $code = 0, array $errors = [])
    {
        parent::__construct($message, $code);
        $this->errors = $errors;
    }

    /**
     * Get validation errors.
     *
     * @return array
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
