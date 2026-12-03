<?php

declare(strict_types=1);

namespace flipbox\keychain\keypair;

use flipbox\keychain\records\KeyChainRecord;

/**
 * The public key algorithms a key pair can use.
 *
 * Read from the certificate with {@see KeyChainRecord::getKeyAlgorithm()}, so consumers can pick a matching signature
 * or encryption algorithm instead of assuming RSA.
 *
 * Other key types have no case, and key pairs using them are rejected: DSA, DH, X25519 and X448, and post-quantum
 * ones such as ML-DSA, which PHP's OpenSSL extension can't identify yet.
 */
enum KeyAlgorithm: string
{
    case Rsa = 'rsa';
    case Ec = 'ec';
    case Ed25519 = 'ed25519';
    case Ed448 = 'ed448';

    /**
     * The algorithm for an `OPENSSL_KEYTYPE_*` value, or null when it isn't one we accept.
     */
    public static function fromOpenSslType(int $type): ?self
    {
        return match ($type) {
            OPENSSL_KEYTYPE_RSA => self::Rsa,
            OPENSSL_KEYTYPE_EC => self::Ec,
            OPENSSL_KEYTYPE_ED25519 => self::Ed25519,
            OPENSSL_KEYTYPE_ED448 => self::Ed448,
            default => null,
        };
    }

    /**
     * The smallest key size, in bits, accepted for new key pairs.
     */
    public function minimumBits(): int
    {
        return match ($this) {
            self::Rsa => 2048,
            self::Ec => 256,
            self::Ed25519, self::Ed448 => 0,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Rsa => 'RSA',
            self::Ec => 'EC',
            self::Ed25519 => 'Ed25519',
            self::Ed448 => 'Ed448',
        };
    }
}
