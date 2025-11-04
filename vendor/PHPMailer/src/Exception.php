<?php

/**
 * Minimal PHPMailer Exception class.
 *
 * This file defines a simple Exception class under the
 * PHPMailer\PHPMailer namespace.  It mirrors the behaviour of
 * the real PHPMailer exception class while avoiding the need to
 * include the entire PHPMailer library.  Having this stub
 * available allows the AuthController to reference
 * `PHPMailer\PHPMailer\Exception` when sending emails without
 * triggering autoload errors.  Should you wish to replace this
 * implementation with the full PHPMailer package, simply
 * overwrite the contents of `vendor/PHPMailer` with the
 * official source code from https://github.com/PHPMailer/PHPMailer.
 */

namespace PHPMailer\PHPMailer;

use Exception as GlobalException;

/**
 * Stub exception handler for PHPMailer.
 */
class Exception extends GlobalException
{
    /**
     * Prettify error message output.
     *
     * @return string
     */
    public function errorMessage(): string
    {
        return '<strong>' . htmlspecialchars($this->getMessage(), ENT_COMPAT | ENT_HTML401) . '</strong><br />\n';
    }
}