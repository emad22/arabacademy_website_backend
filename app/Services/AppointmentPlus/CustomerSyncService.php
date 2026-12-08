<?php

namespace App\Services\AppointmentPlus;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;

class CustomerSyncService
{
    public function __construct(
        private AppointmentPlusClient $client
    ) {}

    public function sync(array $filters = []): array
    {
        $response = $this->client->getCustomers($filters);
        $items    = $response['data'] ?? [];

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($items, &$created, &$updated, &$skipped) {
            foreach ($items as $item) {
                $result = $this->syncOne($item);
                match ($result) {
                    'created' => $created++,
                    'updated' => $updated++,
                    default   => $skipped++,
                };
            }
        });

        return [
            'total'   => count($items),
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    private function syncOne(array $item): string
    {
        $customerId = $item['customer_id'] ?? null;

        if (! $customerId) {
            return 'skipped';
        }

        // --- Parse AP timestamps (MySQL TIMESTAMP safe: 1970-2038) ---
        $apCreated = $this->safeMysqlDatetime($item['signup_date'] ?? null, 'signup');
        $apUpdated = $this->safeMysqlDatetime($item['last_update'] ?? null, 'text');

        // --- Map status_id to readable status ---
        $statusId = $item['status_id'] ?? null;
        $status = (!$statusId || $statusId === '0') ? 'Active' : 'Active'; // AP uses status_id

        // --- Address: AP uses address1/address2 ---
        $address = implode(', ', array_filter([
            $item['address1'] ?? null,
            $item['address2'] ?? null,
        ])) ?: null;

        // --- Phone: AP uses day_phone / night_phone / cell_phone ---
        $homePhone = $item['day_phone'] ?? $item['night_phone'] ?? null;
        $cellPhone  = $item['cell_phone'] ?? null;

        // --- Birth date: AP sends "0" when unknown ---
        $birthDate = null;
        $bd = $item['birth_date'] ?? null;
        if ($bd && $bd !== '0' && $bd !== '00000000' && strlen($bd) >= 8) {
            $birthDate = substr($bd,0,4).'-'.substr($bd,4,2).'-'.substr($bd,6,2);
        }

        // --- Email: AP may concatenate multiple emails with comma/semicolon ---
        // Extract just the first valid email for the indexed column
        $rawEmail = $item['email'] ?? null;
        $primaryEmail = null;
        if ($rawEmail) {
            // Split on common delimiters and take first valid email
            $parts = preg_split('/[;,\s]+/', $rawEmail);
            foreach ($parts as $part) {
                $part = trim($part);
                if ($part && filter_var($part, FILTER_VALIDATE_EMAIL)) {
                    $primaryEmail = $part;
                    break;
                }
            }
            // Fallback: just take up to 191 chars of raw
            if (!$primaryEmail && $rawEmail) {
                $primaryEmail = substr($rawEmail, 0, 191);
            }
        }

        $data = [
            'appointment_plus_c_id'       => $item['c_id'] ?? '2080',
            'first_name'                  => $item['first_name'] ?? null,
            'middle_name'                 => $item['middle_name'] ?? null,
            'last_name'                   => $item['last_name'] ?? null,
            'email'                       => $primaryEmail,
            'home_phone'                  => $homePhone,
            'work_phone'                  => $item['night_phone'] ?? null,
            'cell_phone'                  => $cellPhone,
            'address'                     => $address,
            'city'                        => $item['city'] ?? null,
            'state'                       => $item['state'] ?? null,
            'zip'                         => $item['zip'] ?? null,
            'country'                     => null, // AP doesn't return country
            'birth_date'                  => $birthDate,
            'gender'                      => $item['gender'] ?? null,
            'notes'                       => $item['notes'] ?? null,
            'referral_source'             => $item['referred_by'] ?? null,
            'status'                      => $status,
            'raw_data'                    => $item['raw_data'] ?? $item,
            'ap_created_at'               => $apCreated,
            'ap_updated_at'               => $apUpdated,
        ];

        $customer = Customer::updateOrCreate(
            ['appointment_plus_customer_id' => $customerId],
            $data
        );

        return $customer->wasRecentlyCreated ? 'created' : 'updated';
    }

    /**
     * Safely parse a date from AP into a MySQL DATETIME-compatible string.
     * DATETIME supports 1000-01-01 to 9999-12-31, so no range restriction needed.
     *
     * Accepts:
     *  - 'signup' format: YYYYMMDD  (e.g. "20150424")
     *  - 'text'   format: human-readable (e.g. "Friday, Apr 24th, 2015 11:43pm")
     */
    private function safeMysqlDatetime(?string $value, string $format = 'text'): ?string
    {
        if (empty($value) || $value === '0' || $value === '00000000') {
            return null;
        }

        if ($format === 'signup' && strlen($value) === 8 && is_numeric($value)) {
            $y = substr($value, 0, 4);
            $m = substr($value, 4, 2);
            $d = substr($value, 6, 2);
            return "{$y}-{$m}-{$d} 00:00:00";
        }

        // Human-readable text date
        $ts = @strtotime($value);
        if ($ts === false) {
            return null;
        }

        return date('Y-m-d H:i:s', $ts);
    }
}
