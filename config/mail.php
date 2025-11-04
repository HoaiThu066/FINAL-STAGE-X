<?php
// SMTP configuration for sending OTP emails via PHPMailer.
// Adjust these values to match your email provider settings.  The provided
// credentials use Gmail's SMTP server.  If you change to another
// provider, update the host, port and encryption accordingly.

return [
    'host' => 'smtp.gmail.com',      // SMTP host
    'username' => 'dtngoc.video@gmail.com',  // SMTP account username
    'password' => 'yfdc ojad kfbl argt',     // SMTP account password or app password
    'port' => 587,                  // SMTP port for TLS
    'encryption' => 'tls',          // Encryption type: 'tls' or 'ssl'
    'from_email' => 'no-reply@stagex.local',
    'from_name' => 'StageX'
];