<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use Magento\Sales\Model\ResourceModel\Order as OrderResource;

/**
 * The columns of sales_order an ERP or another module may have filled with tracking data. A column
 * whose name points to personal, sensitive or internal data is neither offered in the settings nor
 * read: the same rule runs again when an order is read, so forcing it into the configuration doesn't
 * help. Names in other languages slip through a list like this one, and a column may hold something
 * else than its name says: PersonalData checks the values too.
 */
class OrderColumns
{
    private const TEXT_TYPES = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'];
    private const DATE_TYPES = ['date', 'datetime', 'timestamp'];

    /** Denied anywhere in a column's name; ERP modules also name columns in their own language. */
    private const DENIED_PARTS = [
        // People and how to reach them
        'customer', 'client', 'kunde', 'mail', 'name', 'naam', 'namn', 'navn', 'sobrenom', 'nazwisk', 'jmen', 'prijmen',
        'soyad', 'contact', 'kontakt', 'person', 'receiver', 'phone', 'telefo', 'mobil', 'mobiel', 'cellul', 'whatsapp',
        'viber', 'login',
        // Where they live
        'address', 'adres', 'endere', 'indirizzo', 'direccion', 'domicil', 'street', 'strasse', 'hausn', 'apart',
        'appart', 'postcode', 'postal_code', 'postalcode', 'cod_postal', 'codpostal', 'code_postal', 'codigo_postal',
        'codice_postale', 'postleitzahl', 'postnum', 'pocztow', 'latitud', 'longitud', 'coordinat', 'geoloc', 'intercom',
        'buzzer', 'concierge', 'instruct', 'istruz', 'anweisung', 'hinweis',
        // Who they are
        'birth', 'geburt', 'geboorte', 'nasteri', 'nascim', 'nacim', 'gender', 'geschlecht', 'identity', 'id_number',
        'idnumber', 'national_id', 'nationalid', 'id_card', 'idcard', 'partita', 'steuer', 'fiscal', 'health', 'medic',
        'allerg', 'prescri', 'rezept', 'reteta', 'diagnos', 'photo', 'foto', 'image', 'picture', 'selfie', 'signature',
        // A shipping label shows the whole address.
        'pdf', 'label_url', 'labelurl', 'label_link', 'label_file', 'label_path',
        // Their devices and visits
        'remote_ip', 'ipaddr', 'ip_addr', 'forwarded', 'user_agent', 'session', 'cookie', 'device', 'fingerprint',
        'browser', 'referer', 'referrer', 'fbclid', 'gclid',
        // Money and secrets
        'protect', 'password', 'secret', 'token', 'hash', 'payment', 'transaction', 'card', 'iban', 'account', 'echeck',
        'last4', 'last_four', 'lastfour', 'sepa', 'mandate', 'invoice', 'currency', 'quote', 'coupon', 'gift', 'voucher',
        'stripe', 'paypal', 'ppcp',
        // What they wrote
        'note', 'comment', 'message', 'remark', 'bemerk', 'opmerk', 'mentiun', 'observ',
        // Where they collect it
        'pickup', 'easybox', 'destinat', 'empfaeng', 'ontvang',
    ];

    /**
     * A courier's name is no person's: a word for "name" is allowed in a column that names one of these
     * (carrier_name, nume_curier).
     */
    private const COURIER_PARTS = ['courier', 'curier', 'carrier', 'provider', 'shipper', 'spediteur', 'transportator', 'vervoerder'];

    /** The parts and words for "name" that COURIER_PARTS allow. */
    private const NAME_PARTS = ['name', 'naam', 'namn', 'navn', 'nume', 'nom', 'nome', 'nombre'];

    /** Denied as a whole word of a column's name ("pin" is also in "shipping", "nume" in "numero"). */
    private const DENIED_WORDS = [
        'nume', 'prenume', 'nom', 'prenom', 'nome', 'cognome', 'nombre', 'apellido', 'apellidos', 'apelido', 'imie',
        'recipient', 'consignee', 'billing', 'user', 'uid', 'ip', 'tel', 'gsm', 'handy', 'cell', 'fax', 'sms',
        'zip', 'plz', 'cap', 'cep', 'psc', 'postnr', 'strada', 'straat', 'rue', 'calle', 'ulica', 'morada', 'house',
        'bloc', 'scara', 'etaj', 'floor', 'sector', 'gate', 'door', 'interfon', 'locker', 'lat', 'lng', 'lon', 'city',
        'oras', 'localitate', 'judet', 'stadt', 'ville', 'citta', 'ciudad', 'region', 'dob', 'age', 'sex', 'cnp', 'cui',
        'cif', 'nif', 'nie', 'dni', 'nip', 'ssn', 'pesel', 'regon', 'cpf', 'cnpj', 'rut', 'idnp', 'bsn', 'kvk', 'ust',
        'ustid', 'siret', 'siren', 'ico', 'dic', 'iva', 'piva', 'passport', 'vat', 'taxvat', 'tax', 'bank', 'swift',
        'bic', 'cc', 'pin', 'otp', 'utm', 'nota', 'obs', 'price', 'amount', 'total', 'discount', 'key', 'keys',
    ];

    /** Not personal, but never tracking data: Magento's own bookkeeping. */
    private const DENIED_COLUMNS = [
        'state', 'status', 'increment_id', 'created_at', 'updated_at', 'applied_rule_ids', 'hold_before_state',
        'hold_before_status', 'dispute_status', 'company',
    ];

    public function __construct(private readonly OrderResource $orderResource)
    {
    }

    /** @return string[] the columns that can be chosen, by name */
    public function getUsable(): array
    {
        $connection = $this->orderResource->getConnection();
        // Not describeTable(): Magento caches it, and would miss a column added or dropped with plain SQL.
        $columns = $connection->fetchPairs(
            'SHOW COLUMNS FROM ' . $connection->quoteIdentifier($this->orderResource->getMainTable())
        );
        $usable = [];

        foreach ($columns as $name => $type) {
            if ($this->isAllowed((string) $name, (string) $type)) {
                $usable[] = (string) $name;
            }
        }

        sort($usable);

        return $usable;
    }

    /** A text or date column whose name doesn't point to personal, sensitive or internal data. */
    public function isAllowed(string $name, string $type): bool
    {
        // "varchar(64)" -> "varchar"
        $type = strtolower((string) strtok($type, '( '));

        return in_array($type, [...self::TEXT_TYPES, ...self::DATE_TYPES], true) && !$this->isDenied($name);
    }

    private function isDenied(string $name): bool
    {
        // "pinCode" -> "pin_code"
        $name = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $name));

        if (in_array($name, self::DENIED_COLUMNS, true)) {
            return true;
        }

        $courier = $this->namesCourier($name);

        foreach (self::DENIED_PARTS as $part) {
            if (str_contains($name, $part) && !($courier && in_array($part, self::NAME_PARTS, true))) {
                return true;
            }
        }

        foreach (array_intersect(preg_split('/[^a-z0-9]+/', $name) ?: [], self::DENIED_WORDS) as $word) {
            if (!($courier && in_array($word, self::NAME_PARTS, true))) {
                return true;
            }
        }

        // Ids in other systems and of related orders: ext_order_id, external_id, relation_parent_real_id,
        // original_increment_id...
        return (bool) preg_match('/(^|_)((ext|external|relation|original|parent|child)_(.*_)?|order_)id$/', $name);
    }

    private function namesCourier(string $name): bool
    {
        foreach (self::COURIER_PARTS as $part) {
            if (str_contains($name, $part)) {
                return true;
            }
        }

        return false;
    }
}
