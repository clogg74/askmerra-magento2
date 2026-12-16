<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Encryption\Encryptor;

/**
 * The pass to one customer's own orders, for a few minutes. Only Magento can create or read it: the
 * browser and AskMerra carry it without learning who the customer is.
 *
 * Encrypted and authenticated (XChaCha20-Poly1305) with a key made from Magento's crypt key for this
 * purpose alone. Not with Magento's Encryptor: its decrypt() lets the text it is given choose the
 * cipher, old ones that don't notice tampering included.
 */
class AccessToken
{
    private const VERSION = 'v1';

    /** What each key made from the crypt key is for, so one can never stand in for the other. */
    private const PURPOSE_TOKEN = 'askmerra/orders/access-token/v1';
    private const PURPOSE_REFERENCE = 'askmerra/orders/customer-reference/v1';

    /** Customer id, store view id, expiry. Always as long, so the token's length says nothing either. */
    private const PAYLOAD_PACK = 'JNJ';
    private const PAYLOAD_UNPACK = 'Jcustomer_id/Nstore_id/Jexpires_at';
    private const PAYLOAD_BYTES = 20;

    private const NONCE_BYTES = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
    private const TAG_BYTES = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES;
    private const KEY_BYTES = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES;

    public function __construct(private readonly DeploymentConfig $deploymentConfig)
    {
    }

    /** @throws \RuntimeException when Magento has no crypt key */
    public function issue(int $customerId, int $storeId, int $lifetimeInSeconds): string
    {
        $nonce = random_bytes(self::NONCE_BYTES);
        $encrypted = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            pack(self::PAYLOAD_PACK, $customerId, $storeId, time() + $lifetimeInSeconds),
            self::VERSION,
            $nonce,
            $this->getNewestKey(self::PURPOSE_TOKEN)
        );

        return self::VERSION . '.' . sodium_bin2base64($nonce . $encrypted, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * Whose orders a token opens; null for anything that is not a valid token of this Magento.
     *
     * @return array{customer_id: int, store_id: int}|null
     */
    public function read(#[\SensitiveParameter] string $token): ?array
    {
        $prefix = self::VERSION . '.';

        if (!str_starts_with($token, $prefix)) {
            return null;
        }

        try {
            $binary = sodium_base642bin(substr($token, strlen($prefix)), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException) {
            return null;
        }

        if (strlen($binary) !== self::NONCE_BYTES + self::PAYLOAD_BYTES + self::TAG_BYTES) {
            return null;
        }

        $nonce = substr($binary, 0, self::NONCE_BYTES);
        $encrypted = substr($binary, self::NONCE_BYTES);

        foreach ($this->getKeys(self::PURPOSE_TOKEN) as $key) {
            $payload = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($encrypted, self::VERSION, $nonce, $key);

            if ($payload !== false) {
                $access = unpack(self::PAYLOAD_UNPACK, $payload);

                return $access['expires_at'] > time()
                    ? ['customer_id' => $access['customer_id'], 'store_id' => $access['store_id']]
                    : null;
            }
        }

        return null;
    }

    /**
     * A stable reference of a customer on a website that doesn't tell who it is: the widget notices
     * by it that somebody else signed in.
     *
     * @throws \RuntimeException when Magento has no crypt key
     */
    public function getCustomerReference(int $customerId, int $websiteId): string
    {
        return substr(
            hash_hmac('sha256', $websiteId . ':' . $customerId, $this->getNewestKey(self::PURPOSE_REFERENCE)),
            0,
            32
        );
    }

    private function getNewestKey(string $purpose): string
    {
        return $this->getKeys($purpose)[0] ?? throw new \RuntimeException('Magento has no crypt key.');
    }

    /**
     * The keys for a purpose, newest first. Magento keeps one crypt key per line and adds a line when
     * the key is changed: tokens made just before still work.
     *
     * @return string[]
     */
    private function getKeys(string $purpose): array
    {
        $cryptKeys = (string) $this->deploymentConfig->get(Encryptor::PARAM_CRYPT_KEY);
        $cryptKeys = preg_split('/\s+/', $cryptKeys, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_map(
            static fn (string $cryptKey) => hash_hkdf('sha256', $cryptKey, self::KEY_BYTES, $purpose),
            array_reverse($cryptKeys)
        );
    }
}
