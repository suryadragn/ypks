<?php

return [
    'adminEmail' => 'admin@example.com',
    'supportEmail' => 'support@example.com',
    'senderEmail' => 'noreply@example.com',
    'senderName' => 'Example.com mailer',
    'user.passwordResetTokenExpire' => 3600,
    'user.passwordMinLength' => 8,
    // Nama Aplikasi & Yayasan (Dinamis dari .env)
    'appName' => getenv('APP_NAME') ?: 'Yapendikra',
    'appShortName' => getenv('APP_SHORT_NAME') ?: 'YPKS',
    'appFullName' => getenv('APP_FULL_NAME') ?: 'Yayasan Pendidikan Karanganyar Surakarta',

    // Rapat Online (JaaS / Jitsi as a Service by 8x8). Semua rahasia dari .env.
    'jaas.appId' => getenv('JAAS_APP_ID') ?: '',
    'jaas.apiKeyId' => getenv('JAAS_API_KEY_ID') ?: '',            // "Key ID" dari dashboard JaaS (tanpa prefix appId)
    'jaas.privateKeyPath' => getenv('JAAS_PRIVATE_KEY_PATH') ?: '', // path file .pk / .pem, di luar git
    'jaas.mauLimit' => (int) (getenv('JAAS_MAU_LIMIT') ?: 20),      // batas aman di bawah 25 MAU gratis (JaaS menghitung per perangkat)
    'meeting.publicBaseUrl' => rtrim(getenv('MEETING_PUBLIC_URL') ?: 'https://rapat.yapendikra.org', '/'),
    'meeting.timezone' => getenv('MEETING_TIMEZONE') ?: 'Asia/Jakarta',
    'meeting.openBeforeMinutes' => 30, // tamu boleh masuk 30 menit sebelum jadwal mulai

    // Rapat Online via Google Meet API (OAuth client dari Google Cloud Console). Rahasia dari .env.
    'google.clientId' => getenv('GOOGLE_CLIENT_ID') ?: '',
    'google.clientSecret' => getenv('GOOGLE_CLIENT_SECRET') ?: '',
];
