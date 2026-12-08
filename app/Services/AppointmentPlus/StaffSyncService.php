<?php

namespace App\Services\AppointmentPlus;

use App\Models\Teacher;
use Illuminate\Support\Facades\DB;

class StaffSyncService
{
    public function __construct(
        private AppointmentPlusClient $client
    ) {
    }

    public function sync(array $filters = []): array
    {
        $response = $this->client->getStaff($filters);

        $items = $this->extractStaff($response);

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use (
            $items,
            &$created,
            &$updated,
            &$skipped
        ) {
            foreach ($items as $staff) {
                $result = $this->syncOne($staff);

                if ($result === 'created') {
                    $created++;
                } elseif ($result === 'updated') {
                    $updated++;
                } else {
                    $skipped++;
                }
            }
        });

        return [
            'total' => count($items),
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }


		private function scalar(mixed $value): ?string
		{
			if ($value === null) {
				return null;
			}

			if (is_array($value)) {
				return null;
			}

			return (string) $value;
		}

	private function syncOne(array $staff): string
	{
		$employeeId = $staff['employee_id'] ?? null;

		if (! $employeeId) {
			return 'skipped';
		}

		$data = [
			'appointment_plus_c_id' =>
				$staff['c_id'] ?? null,

			'appointment_plus_employee_id' =>
				$employeeId,

			'first_name' =>
				$staff['first_name'] ?? null,

			'middle_name' =>
				$staff['middle_name'] ?? null,

			'last_name' =>
				$staff['last_name'] ?? null,

			'screen_name' =>
				$staff['screen_name'] ?? null,

			// 'display' from AP XML is a yes/no boolean (display_for_no_pref), NOT a display name.
			// Use screen_name as display name; fall back to first+last in the model accessor.
			'display_name' =>
				$staff['screen_name'] ?? null,

			'login' =>
				$staff['login'] ?? null,

			'email' =>
				$staff['email'] ?? null,

			'status' =>
				$staff['status'] ?? null,

			'type_id' =>
				$staff['type_id'] ?? null,

			'user_group' =>
				$staff['user_group'] ?? null,

			'company' =>
				$staff['company'] ?? null,

			'bio' =>
				$staff['bio'] ?? null,

			'notes' =>
				$staff['notes'] ?? null,

			'picture_link' =>
				$staff['picture_link'] ?? null,

			'home_phone' =>
				$staff['home_phone'] ?? null,

			'work_phone' =>
				$staff['work_phone'] ?? null,

			'cell_phone' =>
				$staff['cell_phone'] ?? null,

			'address' =>
				$staff['address'] ?? null,

			'city' =>
				$staff['city'] ?? null,

			'state' =>
				$staff['state'] ?? null,

			'zip' =>
				$staff['zip'] ?? null,

			'location_id' =>
				$staff['location_id'] ?? null,

			'timezone_id' =>
				$staff['timezone_id'] ?? null,

			'entity_type_id' =>
				$staff['entity_type_id'] ?? null,

			'sort_order' =>
				$staff['sort_order'] ?? null,

			'raw_data' =>
				$staff['raw_data'] ?? null,
		];

		$teacher = Teacher::updateOrCreate(
			[
				'appointment_plus_employee_id' => $employeeId,
			],
			$data
		);

		if ($teacher->wasRecentlyCreated) {
			return 'created';
		}

		return 'updated';
	}


    private function extractStaff(array $response): array
    {
        $data = $response['data'] ?? [];

        if (! is_array($data)) {
            return [];
        }

        return array_values(
            array_filter(
                $data,
                fn ($item) => is_array($item)
            )
        );
    }
}