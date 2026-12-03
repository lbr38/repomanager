<?php

namespace Controllers\App;

class Csp
{
    /**
     *  Return the nonce allowing the inline scripts of the web interface: every inline <script> tag must have it (nonce attribute)
     *  The nonce is the one of the session, not one per request: the panels, containers and tables loaded in ajax are inserted
     *  in a page sent with this nonce, their inline scripts must have the same one
     */
    public static function nonce(): string
    {
        return $_SESSION['csp_nonce'] ?? '';
    }

    /**
     *  Send the Content-Security-Policy header of the web interface pages
     *  Only the scripts of the application can run: the script files of the web interface and the inline scripts with the nonce of the session
     *  A script injected in a page (e.g. through a value displayed without escaping) is blocked, as inline event handlers (onerror=...) and javascript: links
     *  To only report the violations (browser console) instead of blocking them, replace the header name by 'Content-Security-Policy-Report-Only'
     */
    public static function send(): void
    {
        $scriptSrc = "'self'";

        if (!empty(self::nonce())) {
            $scriptSrc .= " 'nonce-" . self::nonce() . "'";
        }

        header("Content-Security-Policy: default-src 'self'; script-src " . $scriptSrc . "; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self' ws: wss:; object-src 'none'; base-uri 'self'; frame-ancestors 'self'");
    }
}
