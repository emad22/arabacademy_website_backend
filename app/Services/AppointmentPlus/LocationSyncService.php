<?php

namespace App\Services\AppointmentPlus;

use App\Models\Location;
use Illuminate\Support\Facades\DB;

class LocationSyncService
{
    public function __construct(
        private AppointmentPlusClient $client
    ) {}

    public function sync(array $filters = []): array
    {
        $response = $this->client->getLocations($filters);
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
        $locationId = $item['location_id'] ?? null;

        if (! $locationId) {
            return 'skipped';
        }

        $data = [
            'appointment_plus_c_id'        => $item['c_id'] ?? '2080',
            'name'                         => $item['name'] ?? $item['location_name'] ?? null,
            'description'                  => $item['description'] ?? null,
            'phone'                        => $item['phone'] ?? $item['work_phone'] ?? null,
            'email'                        => $item['email'] ?? null,
            'address'                      => $item['address'] ?? null,
            'city'                         => $item['city'] ?? null,
            'state'                        => $item['state'] ?? null,
            'zip'                          => $item['zip'] ?? null,
            'country'                      => $item['country'] ?? null,
            'picture_link'                 => $item['picture_link'] ?? null,
            'timezone_id'                  => $item['timezone_id'] ?? null,
            'sort_order'                   => isset($item['sort_order']) ? (int) $item['sort_order'] : 0,
            'status'                       => $item['status'] ?? 'Active',
            'raw_data'                     => $item,
        ];

        $location = Location::updateOrCreate(
            ['appointment_plus_location_id' => $locationId],
            $data
        );

        return $location->wasRecentlyCreated ? 'created' : 'updated';
    }
}
