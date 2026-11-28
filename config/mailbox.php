<?php

/*
| Buzón compartido que se lee por IMAP en el módulo Correo (spec 010).
| El envío usa la configuración MAIL_* de config/mail.php.
| Los valores reales van solo en el .env del servidor.
*/

return [
    'host' => env('IMAP_HOST'),
    'port' => (int) env('IMAP_PORT', 993),
    'encryption' => env('IMAP_ENCRYPTION', 'ssl'), // ssl | tls | starttls | false
    'validate_cert' => (bool) env('IMAP_VALIDATE_CERT', true),
    'username' => env('IMAP_USERNAME'),
    'password' => env('IMAP_PASSWORD'),
    // Carpeta donde se guarda la copia de lo enviado (cPanel suele usar INBOX.Sent).
    'sent_folder' => env('IMAP_SENT_FOLDER', 'INBOX.Sent'),
    'timeout' => (int) env('IMAP_TIMEOUT', 15),
    'per_page' => 25,
    // Tamaño máximo total de adjuntos al enviar, en KB.
    'max_attachments_kb' => 20 * 1024,
];
