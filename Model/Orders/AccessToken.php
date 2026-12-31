<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use AskMerra\Connector\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Encryption\Encryptor;
use Magento\Store\Model\Store;

/**
 * The pass to one customer's own orders, for a few minutes. Only Magento can create or read it: the
 * browser and AskMerra carry it without learning who the customer is.
 *
 * Encrypted and authenticated (XChaCha20-Poly1305) with a key made for this purpose alone from
 * Magento's crypt key and a random secret in the database (PassSecret). Not with Magento's Encryptor:
 * its decrypt() lets the text it is given choose the cipher, old ones that don't notice tampering
 * included.
 */
class AccessToken
{
    private const VERSION = 'v1';

    /** No pass lives longer, whatever it says: one made with a stolen key can't last for years. */
    private const MAX_LIFETIME = Config::ORDER_TOKEN_MAX_MINUTES * 60;

    /** Web servers whose clocks are a little apart. */
    private const CLOCK_LEEWAY = 60;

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

    public function __construct(
        private readonly DeploymentConfig $deploymentConfig,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly PassSecret $passSecret
    ) {
    }

    /** @throws \RuntimeException when Magento has no crypt key */
    public function issue(int $customerId, int $storeId, int $lifetimeInSeconds): string
    {
        $nonce = random_bytes(self::NONCE_BYTES);
        $expiresAt = time() + min($lifetimeInSeconds, self::MAX_LIFETIME);
        $encrypted = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            pack(self::PAYLOAD_PACK, $customerId, $storeId, $expiresAt),
            self::VERSION,
            $nonce,
            $this->getKey(self::PURPOSE_TOKEN)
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

        $key = $this->findKey(self::PURPOSE_TOKEN);
        $payload = $key === null ? false : sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($binary, self::NONCE_BYTES),
            self::VERSION,
            substr($binary, 0, self::NONCE_BYTES),
            $key
        );

        if ($payload === false) {
            return null;
        }

        $access = unpack(self::PAYLOAD_UNPACK, $payload);
        $now = time();

        return $access['expires_at'] > $now && $access['expires_at'] <= $now + self::MAX_LIFETIME + self::CLOCK_LEEWAY
            ? ['customer_id' => $access['customer_id'], 'store_id' => $access['store_id']]
            : null;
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
            hash_hmac('sha256', $websiteId . ':' . $customerId, $this->getKey(self::PURPOSE_REFERENCE)),
            0,
            32
        );
    }

    private function getKey(string $purpose): string
    {
        return $this->findKey($purpose) ?? throw new \RuntimeException('Magento has no crypt key.');
    }

    /**
     * The key for a purpose in this Magento.
     *
     * Magento keeps one crypt key per line and adds a line when the key is changed. Only the newest
     * counts, for reading too: a key is often changed because it leaked. The tokens of the last minutes
     * stop working with it. The crypt key alone is not enough: app/etc/env.php gets out more often than
     * the database (backups, flaws that read files), and with it anybody could make a token for any
     * customer. So the random secret in the database goes into the key too.
     *
     * A staging copy usually has the crypt key and the database of production. With the base URL in the
     * key, a token from there, where customers may all have the same test password, opens nothing in
     * production.
     */
    private function findKey(string $purpose): ?string
    {
        $cryptKeys = (string) $this->deploymentConfig->get(Encryptor::PARAM_CRYPT_KEY);
        $cryptKeys = preg_split('/\s+/', $cryptKeys, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (!$cryptKeys) {
            return null;
        }

        // The one of the default scope: the same wherever in this Magento it is asked for.
        $baseUrl = (string) $this->scopeConfig->getValue(Store::XML_PATH_SECURE_BASE_URL);

        return hash_hkdf(
            'sha256',
            end($cryptKeys) . $this->passSecret->get(),
            self::KEY_BYTES,
            $purpose . ' ' . $baseUrl
        );
    }
}
