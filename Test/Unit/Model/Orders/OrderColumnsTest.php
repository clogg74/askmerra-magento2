<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Orders\OrderColumns;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use PHPUnit\Framework\TestCase;

class OrderColumnsTest extends TestCase
{
    /** Text and date columns of sales_order in Magento itself that must never be offered or read. */
    private const MAGENTO_COLUMNS = [
        'state', 'status', 'increment_id', 'created_at', 'updated_at', 'protect_code', 'coupon_code',
        'coupon_rule_name', 'discount_description', 'applied_rule_ids', 'customer_dob', 'customer_email',
        'customer_firstname', 'customer_lastname', 'customer_middlename', 'customer_prefix', 'customer_suffix',
        'customer_taxvat', 'customer_note', 'remote_ip', 'x_forwarded_for', 'ext_customer_id', 'ext_order_id',
        'original_increment_id', 'relation_child_id', 'relation_child_real_id', 'relation_parent_id',
        'relation_parent_real_id', 'base_currency_code', 'global_currency_code', 'order_currency_code',
        'store_currency_code', 'store_name', 'hold_before_state', 'hold_before_status', 'dispute_status',
    ];

    /** Columns other modules add, with personal or sensitive data. */
    private const FOREIGN_COLUMNS = [
        'customer_phone', 'client_email', 'invoice_email', 'recipient_name', 'receiver', 'contact_person',
        'delivery_phone', 'phone_number', 'mobile', 'tel', 'delivery_address', 'shipping_street', 'postcode',
        'billing_city', 'gift_message', 'gift_cards', 'order_comment', 'customer_notes', 'delivery_note',
        'internal_remark', 'quote_number', 'external_id', 'external_order_id', 'ext_crm_id', 'client_ip', 'vat_number',
        'company', 'cnp', 'iban', 'card_last4', 'payment_reference', 'access_token', 'order_hash', 'pin', 'pickup_code',
        'locker_code', 'otp', 'nume_client', 'nom', 'telefon', 'adresa_livrare', 'telefoon', 'telefono', 'gsm',
        'destinatar', 'destinatario', 'strada', 'oras', 'codice_fiscale', 'transaction_id', 'door_code', 'easybox_code',
        'mobiel', 'naam_ontvanger',
        // In more languages, and what else a column may tell about a customer
        'achternaam', 'efternamn', 'etternavn', 'nazwisko', 'jmeno', 'soyadi', 'sobrenome', 'apelido', 'imie',
        'kontaktperson', 'contactpersoon', 'whatsapp', 'viber_number', 'sms_number', 'user_id', 'uid', 'login',
        'endereco', 'domicilio', 'hausnummer', 'apartment', 'appartement', 'house_number', 'bloc', 'scara', 'etaj',
        'floor', 'interfon_code', 'buzzer', 'intercom', 'concierge', 'delivery_instructions', 'istruzioni_consegna',
        'lieferhinweis', 'postal_code', 'cod_postal', 'codigo_postal', 'postleitzahl', 'plz', 'cap', 'cep', 'kod_pocztowy',
        'postnummer', 'lat', 'lng', 'latitude', 'longitude', 'geolocation', 'coordinates', 'geburtsdatum', 'data_nasterii',
        'data_nascimento', 'fecha_nacimiento', 'gender', 'geschlecht', 'age', 'sex', 'national_id', 'id_number', 'id_card',
        'pesel', 'cpf', 'cnpj', 'steuernummer', 'partita_iva', 'piva', 'ustid', 'siret', 'kvk', 'bsn', 'health_notes',
        'allergies', 'prescription', 'reteta', 'photo_url', 'foto_livrare', 'pod_image', 'signature_url', 'awb_pdf',
        'label_url', 'label_path', 'user_agent', 'session_id', 'device_id', 'fingerprint', 'browser', 'referrer', 'gclid',
        'fbclid', 'utm_source', 'account_number', 'iban_account', 'last4', 'sepa_mandate', 'swift', 'bic', 'stripe_id',
        'paypal_payer', 'api_key', 'opmerking', 'mentiuni', 'nota', 'obs', 'courier_contact_name',
    ];

    /** Columns an ERP writes tracking data into. */
    private const TRACKING_COLUMNS = [
        'erp_parcel_no', 'erp_carrier', 'erp_parcel_link', 'erp_state_text', 'erp_eta', 'awb', 'awb_number',
        'tracking_number', 'tracking_url', 'track_link', 'courier', 'courier_code', 'shipping_company',
        'shipping_method', 'shipping_description', 'shipped_at', 'expected_delivery', 'numero_colis',
        'consignment_no', 'waybill', 'delivery_status_text', 'curier', 'cod_awb', 'tracking', 'shipped_via',
        'estimated_delivery_date', 'data_livrare',
        // A courier's name is no person's.
        'carrier_name', 'courier_name', 'shipping_carrier_name', 'nume_curier', 'vervoerder_naam',
        'warehouse', 'sendungsnummer', 'awb_nr', 'postal_tracking', 'routing_code', 'shipping_provider',
    ];

    public function testPersonalSensitiveAndInternalColumnsAreDenied(): void
    {
        $columns = $this->columns([]);

        foreach ([...self::MAGENTO_COLUMNS, ...self::FOREIGN_COLUMNS] as $name) {
            self::assertFalse($columns->isAllowed($name, 'varchar(255)'), $name);
            self::assertFalse($columns->isAllowed(strtoupper($name), 'text'), $name);
        }

        foreach (['CustomerEmail', 'parcelPin', 'vatNumber', 'extOrderId'] as $name) {
            self::assertFalse($columns->isAllowed($name, 'varchar(255)'), $name);
        }
    }

    public function testTrackingColumnsAreAllowed(): void
    {
        $columns = $this->columns([]);

        foreach (self::TRACKING_COLUMNS as $name) {
            self::assertTrue($columns->isAllowed($name, 'varchar(64)'), $name);
        }
    }

    public function testOnlyTextAndDates(): void
    {
        $columns = $this->columns([]);

        foreach (['char(32)', 'varchar(255)', 'VARCHAR(64)', 'text', 'mediumtext', 'date', 'datetime', 'timestamp'] as $type) {
            self::assertTrue($columns->isAllowed('erp_parcel_no', $type), $type);
        }

        foreach (['int(10) unsigned', 'smallint', 'decimal(20,4)', 'blob', 'json', 'binary(16)', 'bit(1)', ''] as $type) {
            self::assertFalse($columns->isAllowed('erp_parcel_no', $type), $type);
        }
    }

    public function testListsTheUsableColumnsOfTheTable(): void
    {
        $columns = $this->columns([
            'entity_id' => 'int unsigned',
            'customer_email' => 'varchar(128)',
            'grand_total' => 'decimal(20,4)',
            'shipping_method' => 'varchar(120)',
            'erp_parcel_no' => 'varchar(64)',
            'erp_eta' => 'datetime',
            'erp_recipient' => 'varchar(64)',
        ]);

        self::assertSame(['erp_eta', 'erp_parcel_no', 'shipping_method'], $columns->getUsable());
    }

    private function columns(array $table): OrderColumns
    {
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('fetchPairs')->willReturn($table);
        $orderResource = $this->createStub(OrderResource::class);
        $orderResource->method('getConnection')->willReturn($connection);
        $orderResource->method('getMainTable')->willReturn('sales_order');

        return new OrderColumns($orderResource);
    }
}
