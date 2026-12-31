<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Orders\AccessToken;
use AskMerra\Connector\Model\Orders\PassSecret;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use PHPUnit\Framework\TestCase;

class AccessTokenTest extends TestCase
{
    private const KEY = '0123456789abcdef0123456789abcdef';
    private const NEW_KEY = 'base64ZmVkY2JhOTg3NjU0MzIxMGZlZGNiYTk4NzY1NDMyMTA=';
    private const SECRET = 'the secret in the database, 32 b';
    private const BASE_URL = 'https://www.example.com/';

    public function testReadsTheTokensItIssued(): void
    {
        $tokens = $this->tokens(self::KEY);

        foreach ([[1, 1], [42, 7], [2_147_483_648, 65_535]] as [$customerId, $storeId]) {
            self::assertSame(
                ['customer_id' => $customerId, 'store_id' => $storeId],
                $tokens->read($tokens->issue($customerId, $storeId, 900))
            );
        }
    }

    public function testTokenSaysNothingAndFitsTheContract(): void
    {
        $tokens = $this->tokens(self::KEY);
        $token = $tokens->issue(12345, 1, 900);

        self::assertMatchesRegularExpression('/^v1\.[A-Za-z0-9_-]{80}$/', $token);
        self::assertNotSame($token, $tokens->issue(12345, 1, 900));
        self::assertSame(strlen($token), strlen($tokens->issue(1, 200, 60)));
    }

    public function testExpiredTokenIsRefused(): void
    {
        $tokens = $this->tokens(self::KEY);

        self::assertNull($tokens->read($tokens->issue(1, 1, 0)));
        self::assertNull($tokens->read($tokens->issue(1, 1, -3600)));
        self::assertNotNull($tokens->read($tokens->issue(1, 1, 60)));
    }

    public function testAnyChangedCharacterIsNoticed(): void
    {
        $tokens = $this->tokens(self::KEY);
        $token = $tokens->issue(1, 1, 900);

        for ($i = 0, $length = strlen($token); $i < $length; $i++) {
            foreach (['A', 'b', '-', '.'] as $character) {
                if ($token[$i] !== $character) {
                    self::assertNull($tokens->read(substr_replace($token, $character, $i, 1)), "Position $i");
                }
            }
        }
    }

    public function testTokenOfAnotherMagentoIsRefused(): void
    {
        self::assertNull($this->tokens(self::NEW_KEY)->read($this->tokens(self::KEY)->issue(1, 1, 900)));
    }

    /** A staging copy has the customers and usually the crypt key of production, not its address. */
    public function testTokenOfACopyOnAnotherAddressIsRefused(): void
    {
        $production = $this->tokens(self::KEY);
        $staging = $this->tokens(self::KEY, 'https://staging.example.com/');

        self::assertNull($production->read($staging->issue(5, 2, 900)));
        self::assertNull($staging->read($production->issue(5, 2, 900)));
        self::assertNotSame($production->getCustomerReference(5, 1), $staging->getCustomerReference(5, 1));
    }

    /** The old key stays in env.php; if it leaked, it must not open anybody's orders. */
    public function testAfterAChangeOfTheCryptKeyOnlyTheNewOneCounts(): void
    {
        $old = $this->tokens(self::KEY);
        $rotated = $this->tokens(self::KEY . "\n" . self::NEW_KEY);

        self::assertNull($rotated->read($old->issue(5, 2, 900)));
        self::assertNull($old->read($rotated->issue(5, 2, 900)));
        self::assertSame(['customer_id' => 5, 'store_id' => 2], $rotated->read($rotated->issue(5, 2, 900)));
        self::assertNotNull($this->tokens(self::NEW_KEY)->read($rotated->issue(5, 2, 900)));
    }

    public function testAnythingElseIsRefusedWithoutAnError(): void
    {
        $tokens = $this->tokens(self::KEY);
        $token = $tokens->issue(1, 1, 900);
        $body = substr($token, 3);
        $binary = sodium_base642bin($body, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);

        $malformed = [
            '',
            ' ',
            'v1',
            'v1.',
            $body,
            'v2.' . $body,
            'V1.' . $body,
            'v1.v1.' . $body,
            $token . '=',
            $token . "\n",
            ' ' . $token,
            $token . 'AAAA',
            substr($token, 0, -4),
            'v1.' . base64_encode(random_bytes(60)) . '!',
            'v1.' . str_repeat('A', 80),
            'v1.' . str_repeat('A', 100_000),
            "v1.\0" . $body,
            "v1.\xff\xfe",
            // What Magento's Encryptor writes ("key number:cipher:data"), old ciphers included.
            '0:0:' . base64_encode($binary),
            '0:2:' . base64_encode(random_bytes(32)) . ':' . base64_encode($binary),
            '0:3:' . base64_encode($binary),
            // A JSON web token, as Magento gives to signed-in customers.
            'eyJraWQiOiIxIiwiYWxnIjoiSFMyNTYifQ.eyJ1aWQiOjEsInV0eXBpZCI6M30.c2lnbmF0dXJl',
        ];

        foreach ($malformed as $index => $value) {
            self::assertNull($tokens->read($value), "Case $index");
        }
    }

    public function testCustomerReferenceIsStableAndTellsNothing(): void
    {
        $tokens = $this->tokens(self::KEY);
        $reference = $tokens->getCustomerReference(5, 1);

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $reference);
        self::assertSame($reference, $tokens->getCustomerReference(5, 1));
        self::assertNotSame($reference, $tokens->getCustomerReference(6, 1));
        self::assertNotSame($reference, $tokens->getCustomerReference(5, 2));
        self::assertNotSame($tokens->getCustomerReference(1, 11), $tokens->getCustomerReference(11, 1));
        self::assertNotSame($reference, $this->tokens(self::NEW_KEY)->getCustomerReference(5, 1));
    }

    /** app/etc/env.php gets out more often than the database: its crypt key alone makes no pass. */
    public function testTheCryptKeyAloneMakesNoPass(): void
    {
        $tokens = $this->tokens(self::KEY);
        $later = time() + 600;

        // Made the way the module makes them: accepted, so the forging below is right.
        self::assertSame(['customer_id' => 7, 'store_id' => 1], $tokens->read($this->forge(self::KEY . self::SECRET, 7, 1, $later)));
        self::assertNull($tokens->read($this->forge(self::KEY, 7, 1, $later)));
        self::assertNull($tokens->read($this->forge(self::SECRET, 7, 1, $later)));
    }

    /** Whoever could make a pass anyway gets one for an hour, not for years. */
    public function testNoPassLivesLongerThanAnHour(): void
    {
        $tokens = $this->tokens(self::KEY);
        $material = self::KEY . self::SECRET;

        self::assertNotNull($tokens->read($this->forge($material, 7, 1, time() + 3600)));
        self::assertNotNull($tokens->read($this->forge($material, 7, 1, time() + 3600 + 59)));
        self::assertNull($tokens->read($this->forge($material, 7, 1, time() + 3600 + 120)));
        self::assertNull($tokens->read($this->forge($material, 7, 1, time() + 10 * 365 * 86400)));
        self::assertNull($tokens->read($this->forge($material, 7, 1, PHP_INT_MAX)));
        // Issued for longer, it lasts an hour.
        self::assertNotNull($tokens->read($tokens->issue(7, 1, 10 * 365 * 86400)));
    }

    /** bin/magento askmerra:orders:new-secret ends every pass. */
    public function testANewSecretEndsEveryPass(): void
    {
        $before = $this->tokens(self::KEY);
        $after = $this->tokens(self::KEY, self::BASE_URL, 'a new secret in the database, 32b');

        self::assertNull($after->read($before->issue(5, 2, 900)));
        self::assertNull($before->read($after->issue(5, 2, 900)));
        self::assertNotSame($before->getCustomerReference(5, 1), $after->getCustomerReference(5, 1));
    }

    public function testWithoutACryptKeyNothingIsIssuedOrRead(): void
    {
        $token = $this->tokens(self::KEY)->issue(1, 1, 900);

        self::assertNull($this->tokens('')->read($token));
        self::assertNull($this->tokens(null)->read($token));

        $this->expectException(\RuntimeException::class);
        $this->tokens('')->issue(1, 1, 900);
    }

    private function tokens(?string $cryptKey, string $baseUrl = self::BASE_URL, string $secret = self::SECRET): AccessToken
    {
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn($cryptKey);
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($baseUrl);
        $passSecret = $this->createStub(PassSecret::class);
        $passSecret->method('get')->willReturn($secret);

        return new AccessToken($deploymentConfig, $scopeConfig, $passSecret);
    }

    /** A pass made outside the module, from this key material, as somebody who has it would. */
    private function forge(string $material, int $customerId, int $storeId, int $expiresAt): string
    {
        $key = hash_hkdf('sha256', $material, 32, 'askmerra/orders/access-token/v1 ' . self::BASE_URL);
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $encrypted = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(pack('JNJ', $customerId, $storeId, $expiresAt), 'v1', $nonce, $key);

        return 'v1.' . sodium_bin2base64($nonce . $encrypted, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
