<?php
namespace FastFood\Config;

/**
 * VietQR Quick Link & Callback Configuration
 */
class VietQrConfig {
    public const BANK_CODE = 'BIDV';
    public const ACCOUNT_NUMBER = '96247X3SEC';
    public const ACCOUNT_NAME = 'NGUYEN HIEN TAI';
    public const TEMPLATE = 'compact2';
    public const IMAGE_EXT = 'svg';

    public static function getBankCode(): string {
        return getenv('VIETQR_BANK_CODE') ?: self::BANK_CODE;
    }

    public static function getAccountNumber(): string {
        return getenv('VIETQR_ACCOUNT_NUMBER') ?: self::ACCOUNT_NUMBER;
    }

    public static function getAccountName(): string {
        return getenv('VIETQR_ACCOUNT_NAME') ?: self::ACCOUNT_NAME;
    }

    public static function getQrUrl(string $orderCode, int $amount): string {
        $cleanCode = preg_replace('/[^a-zA-Z0-9-]/', '', strtoupper($orderCode));
        $bank      = self::getBankCode();
        $acc       = self::getAccountNumber();
        $accName   = self::getAccountName();
        $template  = getenv('VIETQR_TEMPLATE') ?: self::TEMPLATE;
        $ext       = getenv('VIETQR_IMAGE_EXT') ?: self::IMAGE_EXT;
        $query     = http_build_query([
            'amount'      => $amount,
            'addInfo'     => $cleanCode,
            'accountName' => $accName,
        ]);
        return "https://img.vietqr.io/image/{$bank}-{$acc}-{$template}.{$ext}?{$query}";
    }
}
