<?php

namespace App\Services\AppointmentPlus;

use App\Models\Service;
use Illuminate\Support\Facades\DB;

class ServiceSyncService
{
    public function __construct(
        private AppointmentPlusClient $client
    ) {}

    public function sync(array $filters = []): array
    {
        $response = $this->client->getServices($filters);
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
        $serviceId = $item['service_id'] ?? null;

        if (! $serviceId) {
            return 'skipped';
        }

        // AP actual field names (from real XML inspection):
        // title            → service name
        // default_service_time → duration in minutes
        // default_cost     → price
        // colorCode        → color hex
        // description      → short description
        // internalDescription → internal notes
        // display          → "yes"/"no" for online booking

        $duration = null;
        if (!empty($item['default_service_time'])) {
            $duration = (int) $item['default_service_time'];
        }

        $price = null;
        if (isset($item['default_cost']) && $item['default_cost'] !== null && $item['default_cost'] !== '') {
            $val = (float) $item['default_cost'];
            if ($val > 0) {
                $price = $val;
            }
        }

        $color = null;
        if (!empty($item['colorCode'])) {
            $color = $item['colorCode'];
        }

        // description: prefer internalDescription, fallback to description field
        $description = $item['internalDescription'] ?? $item['description'] ?? null;

        // allow_online_booking: AP uses "display" = yes/no
        $allowOnline = strtolower($item['display'] ?? 'yes') === 'yes';

        // category: AP uses category_id (numeric), map to string if possible
        $category = null;
        $categoryId = $item['category_id'] ?? null;
        if ($categoryId && $categoryId !== '0') {
            $category = 'Category ' . $categoryId; // will be improved if we get category names
        }

        $data = [
            'appointment_plus_c_id'      => $item['c_id'] ?? '2080',
            'name'                       => $item['title'] ?? $item['name'] ?? null,
            'description'                => $description,
            'duration_minutes'           => $duration,
            'price'                      => $price,
            'currency'                   => 'USD',
            'color'                      => $color,
            'sort_order'                 => isset($item['sort_order']) ? (int) $item['sort_order'] : 0,
            'status'                     => strtolower($item['event'] ?? 'no') === 'yes' ? 'Inactive' : 'Active',
            'category'                   => $category,
            'type_id'                    => $item['service_type'] ?? null,
            'allow_online_booking'       => $allowOnline,
            'buffer_time_minutes'        => 0,
            'location_id'                => $item['location_id'] ?? null,
            'raw_data'                   => $item,
        ];

        $service = Service::updateOrCreate(
            ['appointment_plus_service_id' => $serviceId],
            $data
        );

        return $service->wasRecentlyCreated ? 'created' : 'updated';
    }

}
