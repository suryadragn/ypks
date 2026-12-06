<?php

namespace common\components;

use Yii;
use yii\base\Event;

/**
 * Subdomain khusus rapat (mis. rapat.yapendikra.org, dari MEETING_PUBLIC_URL di .env).
 *
 * Bila request datang lewat host rapat:
 *  - frontend: hanya halaman tamu /r/<kode> yang dilayani; selain itu (termasuk "/")
 *    diarahkan ke dashboard Rapat Online di /admin/meeting.
 *  - backend : beranda admin (/admin/) diarahkan ke /admin/meeting.
 * Host lain (yapendikra.org) tidak terpengaruh.
 */
class MeetingHost
{
    public static function host(): string
    {
        $url = (string) (Yii::$app->params['meeting.publicBaseUrl'] ?? '');
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    public static function isMeetingRequest(): bool
    {
        $host = self::host();
        if ($host === '' || !Yii::$app->request instanceof \yii\web\Request) {
            return false;
        }
        // hostName memakai X-Forwarded-Host bila dari proxy tepercaya (lihat trustedHosts).
        return strtolower((string) Yii::$app->request->hostName) === $host;
    }

    /** Dipasang di frontend: 'on beforeRequest'. */
    public static function frontendBeforeRequest(Event $event): void
    {
        if (!self::isMeetingRequest()) {
            return;
        }
        $path = trim(Yii::$app->request->pathInfo, '/');
        if (preg_match('#^r/[a-z0-9]+$#', $path)) {
            return; // halaman tamu
        }
        self::redirect('/admin/meeting');
    }

    /** Dipasang di backend: 'on beforeRequest'. */
    public static function backendBeforeRequest(Event $event): void
    {
        if (!self::isMeetingRequest()) {
            return;
        }
        $path = trim(Yii::$app->request->pathInfo, '/');
        if ($path === '' || $path === 'site/index') {
            self::redirect(Yii::$app->request->baseUrl . '/meeting');
        }
    }

    private static function redirect(string $url): void
    {
        Yii::$app->response->redirect($url, 302)->send();
        Yii::$app->end();
    }
}
