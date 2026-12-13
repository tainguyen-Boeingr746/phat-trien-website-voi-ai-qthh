<?php
namespace FastFood\Config;

/**
 * SePay & VietQR Configuration
 */
class SepayConfig {
    public const BANK_CODE = 'BIDV';
    public const ACCOUNT_NUMBER = '96247X3SEC';
    public const ACCOUNT_NAME = 'NGUYEN HIEN TAI';
    public const TEMPLATE = 'compact';

    public static function getBankCode(): string {
        return getenv('SEPAY_BANK_CODE') ?: self::BANK_CODE;
    }

    public static function getAccountNumber(): string {
        return getenv('SEPAY_ACCOUNT_NUMBER') ?: self::ACCOUNT_NUMBER;
    }

    public static function getAccountName(): string {
        return getenv('SEPAY_ACCOUNT_NAME') ?: self::ACCOUNT_NAME;
    }

    public static function getQrUrl(string $orderCode, int $amount): string {
        $cleanCode = preg_replace('/[^a-zA-Z0-9-]/', '', strtoupper($orderCode));
        $params = [
            'acc'      => self::getAccountNumber(),
            'bank'     => self::getBankCode(),
            'amount'   => $amount,
            'des'      => $cleanCode,
            'template' => self::TEMPLATE,
        ];
        return 'https://qr.sepay.vn/img?' . http_build_query($params);
    }
}
