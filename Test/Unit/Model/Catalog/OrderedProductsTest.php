<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Catalog;

use AskMerra\Connector\Model\Catalog\OrderedProducts;
use AskMerra\Connector\Model\Config;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use PHPUnit\Framework\TestCase;

class OrderedProductsTest extends TestCase
{
    private const LINES = [
        'simple' => ['product_id' => 5, 'sku' => 'MUG', 'super_product_config' => null],
        // The line of a configurable has the configurable's id, with the chosen variant's SKU.
        'configurable' => ['product_id' => 60, 'sku' => 'SHIRT-RED-M', 'super_product_config' => null],
        'grouped part' => [
            'product_id' => 41,
            'sku' => 'STRAP-6',
            'super_product_config' => ['product_type' => 'grouped', 'product_id' => '45'],
        ],
        'deleted' => ['product_id' => 99, 'sku' => 'GONE', 'super_product_config' => null],
        'not grouped' => [
            'product_id' => 7,
            'sku' => 'BAG',
            'super_product_config' => ['product_type' => 'other', 'product_id' => '8'],
        ],
        'grouped without an id' => [
            'product_id' => 9,
            'sku' => 'BALL',
            'super_product_config' => ['product_type' => 'grouped'],
        ],
    ];

    public function testProductIds(): void
    {
        self::assertSame(
            [
                'simple' => ['product_id' => 5, 'external_id' => '5'],
                'configurable' => ['product_id' => 60, 'external_id' => '60'],
                'grouped part' => ['product_id' => 45, 'external_id' => '45'],
                'deleted' => ['product_id' => 99, 'external_id' => '99'],
                'not grouped' => ['product_id' => 7, 'external_id' => '7'],
                'grouped without an id' => ['product_id' => 9, 'external_id' => '9'],
            ],
            $this->orderedProducts(Config::IDENTIFIER_ID)->identify(self::LINES, 1)
        );
    }

    public function testSkusAreThoseOfTheProductItself(): void
    {
        self::assertSame(
            [
                'simple' => ['product_id' => 5, 'external_id' => 'MUG'],
                'configurable' => ['product_id' => 60, 'external_id' => 'SHIRT'],
                'grouped part' => ['product_id' => 45, 'external_id' => 'STRAP-SET'],
                'deleted' => ['product_id' => 99, 'external_id' => 'GONE'],
                'not grouped' => ['product_id' => 7, 'external_id' => 'BAG'],
                'grouped without an id' => ['product_id' => 9, 'external_id' => 'BALL'],
            ],
            $this->orderedProducts(Config::IDENTIFIER_SKU)->identify(self::LINES, 1)
        );
    }

    public function testNoLines(): void
    {
        self::assertSame([], $this->orderedProducts(Config::IDENTIFIER_SKU)->identify([], 1));
    }

    private function orderedProducts(string $identifier): OrderedProducts
    {
        $config = $this->createStub(Config::class);
        $config->method('getProductIdentifier')->willReturn($identifier);
        $skus = [5 => 'MUG', 60 => 'SHIRT', 45 => 'STRAP-SET', 7 => 'BAG', 9 => 'BALL'];
        $productResource = $this->createStub(ProductResource::class);
        $productResource->method('getProductsSku')->willReturnCallback(
            static function (array $ids) use ($skus): array {
                $rows = [];

                foreach (array_intersect_key($skus, array_flip($ids)) as $id => $sku) {
                    $rows[] = ['entity_id' => (string) $id, 'sku' => $sku];
                }

                return $rows;
            }
        );

        return new OrderedProducts($config, $productResource);
    }
}
