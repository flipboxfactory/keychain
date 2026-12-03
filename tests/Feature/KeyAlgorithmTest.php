<?php

declare(strict_types=1);

use flipbox\keychain\KeyChain;
use flipbox\keychain\keypair\Byok;
use flipbox\keychain\keypair\KeyAlgorithm;
use flipbox\keychain\keypair\OpenSSL;
use flipbox\keychain\records\KeyChainRecord;

/**
 * A self-signed key pair from `openssl_pkey_new()` options.
 *
 * @param  array<string, mixed>  $options
 * @return array{string, string}
 */
function selfSignedPair(array $options): array
{
    $privateKey = openssl_pkey_new($options);
    $csr = openssl_csr_new(['commonName' => 'keychain.test'], $privateKey, ['digest_alg' => 'sha256']);
    openssl_x509_export(openssl_csr_sign($csr, null, $privateKey, 1, ['digest_alg' => 'sha256']), $certificate);
    openssl_pkey_export($privateKey, $key);

    return [$key, $certificate];
}

/**
 * @param  array{string, string}  $pair
 */
function byokRecord(array $pair): KeyChainRecord
{
    $record = new KeyChainRecord(['class' => Byok::class, 'pluginHandle' => 'keychain']);
    $record->setSubmittedKeyPair(...$pair);

    return $record;
}

it('generates 3072-bit RSA key pairs by default', function () {
    $record = new OpenSSL()->create();

    expect($record->getKeyAlgorithm())->toBe(KeyAlgorithm::Rsa)
        ->and($record->getKeyBits())->toBe(3072)
        ->and(KeyChain::getInstance()->getSettings()->opensslDefaults['keyBits'])->toBe(3072);
});

it('reads the algorithm and size from the certificate', function (array $options, KeyAlgorithm $algorithm, int $bits) {
    $record = byokRecord(selfSignedPair($options));

    expect(KeyChain::getInstance()->getService()->save($record))->toBeTrue($record->errors()->toJson());

    // Encrypted at rest: reload so the certificate has to be decrypted
    $reloaded = KeyChainRecord::find($record->id);
    expect($reloaded->getKeyAlgorithm())->toBe($algorithm)
        ->and($reloaded->getKeyBits())->toBe($bits);
})->with([
    'RSA 2048' => [['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048], KeyAlgorithm::Rsa, 2048],
    'EC P-256' => [['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'], KeyAlgorithm::Ec, 256],
    'EC P-384' => [['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1'], KeyAlgorithm::Ec, 384],
]);

it('rejects a new key pair below the minimum size', function (array $options, string $message) {
    $record = byokRecord(selfSignedPair($options));

    expect(KeyChain::getInstance()->getService()->save($record))->toBeFalse()
        ->and($record->exists)->toBeFalse()
        ->and($record->errors()->first('certificate'))->toBe($message);
})->with([
    'RSA 1024' => [['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 1024], 'RSA keys must be at least 2048 bits; this one is 1024.'],
    'EC P-224' => [['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp224r1'], 'EC keys must be at least 256 bits; this one is 224.'],
]);

it('rejects key types it doesn’t support', function () {
    $record = byokRecord(selfSignedPair(['private_key_type' => OPENSSL_KEYTYPE_DSA, 'private_key_bits' => 2048]));

    expect($record->getKeyAlgorithm())->toBeNull()
        ->and(KeyChain::getInstance()->getService()->save($record))->toBeFalse()
        ->and($record->errors()->first('certificate'))->toContain('key type isn’t supported');
});

it('keeps an existing weak key pair editable, but won’t take a new weak one', function () {
    $weak = byokRecord(selfSignedPair(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 1024]));
    // As if saved by an earlier version, before the minimum
    expect(KeyChain::getInstance()->getService()->save($weak, runValidation: false))->toBeTrue();

    $record = KeyChainRecord::find($weak->id);
    $record->setSubmittedKeyPair('', $weak->getDecryptedCertificate());
    $record->description = 'Rotate me';
    expect(KeyChain::getInstance()->getService()->save($record))->toBeTrue($record->errors()->toJson());

    $record->setSubmittedKeyPair(...selfSignedPair(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 1024]));
    expect(KeyChain::getInstance()->getService()->save($record))->toBeFalse()
        ->and($record->errors()->first('certificate'))->toContain('at least 2048 bits');
});

it('has no algorithm for a certificate it can’t read', function () {
    $record = new KeyChainRecord;
    $record->setKeyPair('', 'not a certificate');

    expect($record->getKeyAlgorithm())->toBeNull()
        ->and($record->getKeyBits())->toBeNull();
});
