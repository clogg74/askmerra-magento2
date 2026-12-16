<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use Magento\Sales\Model\ResourceModel\Order as OrderResource;

/**
 * The columns of sales_order an ERP or another module may have filled with tracking data. A column
 * whose name points to personal, sensitive or internal data is neither offered in the settings nor
 * read: the same rule runs again when an order is read, so forcing it into the configuration doesn't
 * help. It goes by the name only; what a column really holds is for whoever chooses it to check.
 */
class OrderColumns
{
    private const TEXT_TYPES = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'];
    private const DATE_TYPES = ['date', 'datetime', 'timestamp'];

    /** Denied anywhere in a column's name; ERP modules also name columns in their own language. */
    private const DENIED_PARTS = [
        'customer', 'client', 'kunde', 'mail', 'name', 'phone', 'telefo', 'mobil', 'mobiel', 'address', 'adres',
        'indirizzo', 'direccion', 'street', 'strasse', 'postcode', 'birth', 'remote_ip', 'forwarded', 'protect',
        'password', 'secret', 'token', 'hash', 'signature', 'payment', 'transaction', 'card', 'iban', 'invoice',
        'fiscal', 'currency', 'quote', 'coupon', 'gift', 'voucher', 'note', 'comment', 'message', 'remark', 'bemerk',
        'observ', 'pickup', 'easybox', 'destinat', 'empfaeng', 'ontvang',
    ];

    /** Denied as a whole word of a column's name ("pin" is also in "shipping", "nume" in "numero"). */
    private const DENIED_WORDS = [
        'nume', 'prenume', 'nom', 'prenom', 'nome', 'cognome', 'nombre', 'apellido', 'apellidos', 'naam', 'contact',
        'recipient', 'receiver', 'consignee', 'billing', 'ip', 'tel', 'gsm', 'handy', 'cell', 'fax', 'zip', 'strada',
        'straat', 'rue', 'calle', 'city', 'oras', 'localitate', 'judet', 'stadt', 'ville', 'citta', 'ciudad', 'region',
        'dob', 'cnp', 'cui', 'cif', 'nif', 'dni', 'nip', 'ssn', 'passport', 'vat', 'taxvat', 'tax', 'bank', 'cc', 'pin',
        'otp', 'locker', 'door', 'interfon', 'price', 'amount', 'total', 'discount',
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

        foreach (self::DENIED_PARTS as $part) {
            if (str_contains($name, $part)) {
                return true;
            }
        }

        if (array_intersect(preg_split('/[^a-z0-9]+/', $name) ?: [], self::DENIED_WORDS)) {
            return true;
        }

        // Ids in other systems and of related orders: ext_order_id, external_id, relation_parent_real_id,
        // original_increment_id...
        return (bool) preg_match('/(^|_)((ext|external|relation|original|parent|child)_(.*_)?|order_)id$/', $name);
    }
}
