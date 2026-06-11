<?php
if (!defined('ABSPATH')) exit;

/**
 * Cart & wallet cookie utilities.
 * (Front-end JS uses localStorage; AJAX endpoints sync it server-side.)
 */
class PSC_Cart {

    const CART_COOKIE   = 'psc_cart';
    const WALLET_COOKIE = 'psc_wallet';

    /**
     * Return normalized cart array.
     * Each item: ['id' => int, 'qty' => int, 'value' => float, 'catalog_id' => int, 'title' => string]
     */
    public static function get_cart() {
        $raw  = isset($_COOKIE[self::CART_COOKIE]) ? wp_unslash($_COOKIE[self::CART_COOKIE]) : '[]';
        $cart = json_decode($raw, true);
        return is_array($cart) ? $cart : [];
    }

    /**
     * Persist cart to cookie (1 week).
     */
    public static function set_cart($cart) {
        $json = wp_json_encode(array_values($cart));
        setcookie(self::CART_COOKIE, $json, time() + DAY_IN_SECONDS * 7, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);
        $_COOKIE[self::CART_COOKIE] = $json;
    }

    /**
     * Wallet data as array:
     * [
     *   'code_id'    => int,
     *   'code'       => string,
     *   'balance'    => float,
     *   'catalog_id' => int,
     *   'assigned'   => [name,email,phone,address1,address2,city,state,postal_code,country]
     * ]
     */
    public static function get_wallet() {
        $raw    = isset($_COOKIE[self::WALLET_COOKIE]) ? wp_unslash($_COOKIE[self::WALLET_COOKIE]) : '{}';
        $wallet = json_decode($raw, true);
        return is_array($wallet) ? $wallet : [];
    }

    /**
     * Persist wallet to cookie (1 week).
     */
    public static function set_wallet($wallet) {
        $json = wp_json_encode($wallet);
        setcookie(self::WALLET_COOKIE, $json, time() + DAY_IN_SECONDS * 7, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);
        $_COOKIE[self::WALLET_COOKIE] = $json;
    }

    public static function clear_cart() {
        setcookie(self::CART_COOKIE, '', time() - HOUR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);
        unset($_COOKIE[self::CART_COOKIE]);
    }

    public static function clear_wallet() {
        setcookie(self::WALLET_COOKIE, '', time() - HOUR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);
        unset($_COOKIE[self::WALLET_COOKIE]);
    }
}
