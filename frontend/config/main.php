<?php

$params = array_merge(
    require __DIR__ . '/../../common/config/params.php',
    require __DIR__ . '/../../common/config/params-local.php',
    require __DIR__ . '/params.php',
    require __DIR__ . '/params-local.php'
);

return [
    'id' => 'app-frontend',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'controllerNamespace' => 'frontend\controllers',
    // rapat.yapendikra.org (MEETING_PUBLIC_URL) → hanya /r/<kode>, sisanya ke dashboard rapat
    'on beforeRequest' => [\common\components\MeetingHost::class, 'frontendBeforeRequest'],
    'components' => [
        'request' => [
            'csrfParam' => '_csrf-frontend',
            'baseUrl' => '',
            // Percaya header X-Forwarded-* dari reverse proxy (Cloudflare) supaya
            // Yii mendeteksi skema https dengan benar saat generate URL absolut
            // (og:image, og:url, sitemap, dll), bukan http dari koneksi origin.
            'trustedHosts' => [
                '0.0.0.0/0' => [
                    'X-Forwarded-Host',
                    'X-Forwarded-For',
                    'X-Forwarded-Proto',
                ],
            ],
        ],
        'assetManager' => [
            'basePath' => '@app/../public/assets',
            'baseUrl' => '/assets',
            'appendTimestamp' => true,
        ],
        'user' => [
            'identityClass' => 'common\models\User',
            'enableAutoLogin' => true,
            'identityCookie' => ['name' => '_identity-frontend', 'httpOnly' => true],
        ],
        'session' => [
            // this is the name of the session cookie used for login on the frontend
            'name' => 'advanced-frontend',
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => \yii\log\FileTarget::class,
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
                'sitemap.xml' => 'site/sitemap',
                'program' => 'site/program',
                'program/<slug:[\w\-]+>' => 'site/view-program',
                'r/<code:[a-z0-9]+>' => 'rapat/join',
                'kebijakan-privasi' => 'site/privacy',
            ],
        ],
    ],
    'params' => $params,
];
