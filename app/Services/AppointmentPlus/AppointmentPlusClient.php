<?php

namespace App\Services\AppointmentPlus;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AppointmentPlusClient
{
    private function request(): PendingRequest
    {
        $baseUrl = config('services.appointment_plus.base_url');
        $siteId = config('services.appointment_plus.site_id');
        $apiKey = config('services.appointment_plus.api_key');

        if (! $baseUrl || ! $siteId || ! $apiKey) {
            throw new RuntimeException(
                'AppointmentPlus credentials are not configured.'
            );
        }

        $verifySsl = filter_var(config('services.appointment_plus.verify_ssl', true), FILTER_VALIDATE_BOOLEAN);

        return Http::baseUrl(rtrim($baseUrl, '/').'/')
					->withBasicAuth($siteId, $apiKey)
					->acceptJson()
					->asJson()
					->when(
						!$verifySsl,
						fn ($http) => $http->withoutVerifying()
					)
					->timeout(20)
					->retry(2, 200, throw: false);
    }

    /**
     * Get default c_id from config or fallback to 2080.
     */
    public function getDefaultCId(): string
    {
        return (string) config('services.appointment_plus.c_id', '2080');
    }

    /**
     * Safely parse an XML string from AppointmentPlus.
     *
     * AP sometimes returns:
     *  - Unterminated CDATA sections  (e.g. long service descriptions cut off)
     *  - Raw control characters that are illegal in XML 1.0
     *  - Encoding issues
     *
     * Strategy:
     *  1. Strip illegal XML 1.0 control characters.
     *  2. Close any unterminated <![CDATA[ blocks.
     *  3. Try simplexml_load_string() with libxml error suppression.
     *  4. If that fails, strip ALL CDATA wrappers (content is kept) and retry.
     *  5. Throw only if both attempts fail.
     */
    private function parseXml(string $body, string $context = 'response'): \SimpleXMLElement
    {
        // ── 1. Strip illegal XML 1.0 characters (control chars except tab/LF/CR) ──
        $body = preg_replace(
            '/[^\x09\x0A\x0D\x20-\xD7FF\xE000-\xFFFD]/u',
            '',
            $body
        ) ?? $body;

        // ── 2. Close any unterminated CDATA sections ──
        //    Count opening vs closing CDATA markers and append the missing ]]>
        $opens  = substr_count($body, '<![CDATA[');
        $closes = substr_count($body, ']]>');
        if ($opens > $closes) {
            $body .= str_repeat(']]>', $opens - $closes);
        }

        // ── 3. First parse attempt ──
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        if ($xml !== false) {
            return $xml;
        }

        // ── 4. Fallback: strip CDATA wrappers entirely, keep inner content ──
        //    Replace <![CDATA[...]]>  with the raw text (XML-escaped)
        $stripped = preg_replace_callback(
            '/<!\[CDATA\[(.*?)\]\]>/s',
            fn($m) => htmlspecialchars($m[1], ENT_XML1, 'UTF-8'),
            $body
        ) ?? $body;

        libxml_use_internal_errors(true);
        $xml2 = simplexml_load_string($stripped);
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        if ($xml2 !== false) {
            return $xml2;
        }

        // ── 5. Both attempts failed ──
        $errorMsg = implode('; ', array_map(
            fn($e) => "line {$e->line}: " . trim($e->message),
            $errors
        ));

        throw new RuntimeException(
            "AppointmentPlus returned unparseable XML for {$context}. Errors: {$errorMsg}"
        );
    }

    public function get(string $endpoint, array $query = []): array
    {
        return $this->request()
            ->get(ltrim($endpoint, '/'), $query)
            ->throw()
            ->json() ?? [];
    }

    public function post(string $endpoint, array $data = []): array
    {
        return $this->request()
            ->post(ltrim($endpoint, '/'), $data)
            ->throw()
            ->json() ?? [];
    }

    public function put(string $endpoint, array $data = []): array
    {
        return $this->request()
            ->put(ltrim($endpoint, '/'), $data)
            ->throw()
            ->json() ?? [];
    }

    public function delete(string $endpoint): array
    {
        return $this->request()
            ->delete(ltrim($endpoint, '/'))
            ->throw()
            ->json() ?? [];
    }
	
	/**
	public function getStaff(array $filters = []): array
	{
		$response = $this->request()
			->asForm()
			->post('Staff/GetStaff', $filters);

		dd([
			'status' => $response->status(),
			'content_type' => $response->header('Content-Type'),
			'body' => $response->body(),
			'json' => $response->json(),
		]);

		return $response->json() ?? [];
	}
	**/

		public function getStaff(array $filters = []): array
		{
			$response = $this->request()
				->asForm()
				->post('Staff/GetStaff', $filters)
				->throw();

			$xml = $this->parseXml($response->body());

			if ($xml === false) {
				throw new \RuntimeException(
					'AppointmentPlus returned invalid XML.'
				);
			}

			$staff = [];

			foreach ($xml->data->staff ?? [] as $item) {
				$staff[] = [
					'c_id' => $this->xmlValue($item, 'c_id'),
					'employee_id' => $this->xmlValue($item, 'employee_id'),

					'first_name' => $this->xmlValue($item, 'first_name'),
					'middle_name' => $this->xmlValue($item, 'middle_name'),
					'last_name' => $this->xmlValue($item, 'last_name'),
					'screen_name' => $this->xmlValue($item, 'screen_name'),
					'display' => $this->xmlValue($item, 'display'),

					'company' => $this->xmlValue($item, 'company'),
					'picture_link' => $this->xmlValue($item, 'picture_link'),
					'bio' => $this->xmlValue($item, 'bio'),
					'notes' => $this->xmlValue($item, 'notes'),

					'login' => $this->xmlValue($item, 'login'),
					'status' => $this->xmlValue($item, 'status'),
					'user_group' => $this->xmlValue($item, 'user_group'),
					'email' => $this->xmlValue($item, 'email'),
					'type_id' => $this->xmlValue($item, 'type_id'),

					'home_phone' => $this->xmlValue($item, 'home_phone'),
					'work_phone' => $this->xmlValue($item, 'work_phone'),
					'cell_phone' => $this->xmlValue($item, 'cell_phone'),

					'address' => $this->xmlValue($item, 'address'),
					'city' => $this->xmlValue($item, 'city'),
					'state' => $this->xmlValue($item, 'state'),
					'zip' => $this->xmlValue($item, 'zip'),

					'timezone_id' => $this->xmlValue($item, 'timezone_id'),
					'entity_type_id' => $this->xmlValue($item, 'entity_type_id'),
					'sort_order' => $this->xmlValue($item, 'sort_order'),
					'location_id' => $this->xmlValue($item, 'location_id'),

					'first_appt_time_Monday' =>
						$this->xmlValue($item, 'first_appt_time_Monday'),

					'last_appt_time_Monday' =>
						$this->xmlValue($item, 'last_appt_time_Monday'),

					'off_Monday' =>
						$this->xmlValue($item, 'off_Monday'),

					'first_appt_time_Tuesday' =>
						$this->xmlValue($item, 'first_appt_time_Tuesday'),

					'last_appt_time_Tuesday' =>
						$this->xmlValue($item, 'last_appt_time_Tuesday'),

					'off_Tuesday' =>
						$this->xmlValue($item, 'off_Tuesday'),

					'first_appt_time_Wednesday' =>
						$this->xmlValue($item, 'first_appt_time_Wednesday'),

					'last_appt_time_Wednesday' =>
						$this->xmlValue($item, 'last_appt_time_Wednesday'),

					'off_Wednesday' =>
						$this->xmlValue($item, 'off_Wednesday'),

					'first_appt_time_Thursday' =>
						$this->xmlValue($item, 'first_appt_time_Thursday'),

					'last_appt_time_Thursday' =>
						$this->xmlValue($item, 'last_appt_time_Thursday'),

					'off_Thursday' =>
						$this->xmlValue($item, 'off_Thursday'),

					'first_appt_time_Friday' =>
						$this->xmlValue($item, 'first_appt_time_Friday'),

					'last_appt_time_Friday' =>
						$this->xmlValue($item, 'last_appt_time_Friday'),

					'off_Friday' =>
						$this->xmlValue($item, 'off_Friday'),

					'first_appt_time_Saturday' =>
						$this->xmlValue($item, 'first_appt_time_Saturday'),

					'last_appt_time_Saturday' =>
						$this->xmlValue($item, 'last_appt_time_Saturday'),

					'off_Saturday' =>
						$this->xmlValue($item, 'off_Saturday'),

					'first_appt_time_Sunday' =>
						$this->xmlValue($item, 'first_appt_time_Sunday'),

					'last_appt_time_Sunday' =>
						$this->xmlValue($item, 'last_appt_time_Sunday'),

					'off_Sunday' =>
						$this->xmlValue($item, 'off_Sunday'),

					'appt_start_times' =>
						$this->xmlValue($item, 'appt_start_times'),

					'email_reminder_advance' =>
						$this->xmlValue($item, 'email_reminder_advance'),

					'display_for_no_pref' =>
						$this->xmlValue($item, 'display_for_no_pref'),

					'raw_data' => $this->xmlToArray($item),
				];
			}

			return [
				'resource' => (string) ($xml->resource ?? ''),
				'action' => (string) ($xml->action ?? ''),
				'request' => (string) ($xml->request ?? ''),
				'result' => (string) ($xml->result ?? ''),
				'count' => count($staff),
				'errors' => [],
				'data' => $staff,
			];
		}

		/**
		 * Get a single XML value.
		 */
		private function xmlValue( \SimpleXMLElement $item, string $field ): ?string {
			if (!isset($item->{$field})) {
				return null;
			}

			$value = trim((string) $item->{$field});

			return $value === '' ? null : $value;
		}

		/**
		 * Convert the complete XML staff record to an array.
		 */
		private function xmlToArray( \SimpleXMLElement $item ): array {
			$result = [];

			foreach ($item->children() as $child) {
				$key = $child->getName();
				$value = trim((string) $child);

				$result[$key] = $value === '' ? null : $value;
			}

			return $result;
		}




	/**
	 * Convert empty XML nodes represented as [] into null.
	 */
	private function normalizeXmlData(mixed $value): mixed
	{
		if (is_array($value)) {
			if ($value === []) {
				return null;
			}

			foreach ($value as $key => $item) {
				$value[$key] = $this->normalizeXmlData($item);
			}
		}

		return $value;
	}


	/**
	 * Get all services/lessons from AppointmentPlus.
	 */
	public function getServices(array $filters = []): array
	{
		$payload = array_merge([
			'response_type' => 'xml',
			'c_id'          => '2080',
		], $filters);

		$response = $this->request()
			->asForm()
			->post('Services/GetServices', $payload)
			->throw();

		$xml = $this->parseXml($response->body());

		if ($xml === false) {
			throw new \RuntimeException('AppointmentPlus returned invalid XML for GetServices.');
		}

		$services = [];
		foreach ($xml->data->service ?? [] as $item) {
			$services[] = $this->xmlToArray($item) + ['service_id' => $this->xmlValue($item, 'service_id')];
		}

		return [
			'result' => (string) ($xml->result ?? ''),
			'count'  => count($services),
			'data'   => $services,
		];
	}

	/**
	 * Get all locations from AppointmentPlus.
	 */
	public function getLocations(array $filters = []): array
	{
		$payload = array_merge([
			'response_type' => 'xml',
			'c_id'          => '2080',
		], $filters);

		$response = $this->request()
			->asForm()
			->post('Locations/GetLocations', $payload)
			->throw();

		$xml = $this->parseXml($response->body());

		if ($xml === false) {
			throw new \RuntimeException('AppointmentPlus returned invalid XML for GetLocations.');
		}

		$locations = [];
		foreach ($xml->data->location ?? [] as $item) {
			$locations[] = $this->xmlToArray($item) + ['location_id' => $this->xmlValue($item, 'location_id')];
		}

		return [
			'result' => (string) ($xml->result ?? ''),
			'count'  => count($locations),
			'data'   => $locations,
		];
	}

	/**
	 * Get customers list (paginated) from AppointmentPlus.
	 */
	public function getCustomers(array $filters = []): array
	{
		$payload = array_merge([
			'response_type' => 'xml',
			'c_id'          => '2080',
		], $filters);

		$response = $this->request()
			->asForm()
			->post('Customers/GetCustomers', $payload)
			->throw();

		$xml = $this->parseXml($response->body());

		if ($xml === false) {
			throw new \RuntimeException('AppointmentPlus returned invalid XML for GetCustomers.');
		}

		$customers = [];
		foreach ($xml->data->customer ?? [] as $item) {
			$raw = $this->xmlToArray($item);
			$customers[] = [
				'customer_id'   => $this->xmlValue($item, 'customer_id'),
				'c_id'          => $this->xmlValue($item, 'c_id'),
				'first_name'    => $this->xmlValue($item, 'first_name'),
				'middle_name'   => $this->xmlValue($item, 'middle_name'),
				'last_name'     => $this->xmlValue($item, 'last_name'),
				'email'         => $this->xmlValue($item, 'email'),        // may be multi-email string
				'day_phone'     => $this->xmlValue($item, 'day_phone'),    // AP field
				'night_phone'   => $this->xmlValue($item, 'night_phone'),  // AP field
				'cell_phone'    => $this->xmlValue($item, 'cell_phone'),
				'address1'      => $this->xmlValue($item, 'address1'),     // AP field
				'address2'      => $this->xmlValue($item, 'address2'),     // AP field
				'city'          => $this->xmlValue($item, 'city'),
				'state'         => $this->xmlValue($item, 'state'),
				'zip'           => $this->xmlValue($item, 'zip'),
				'birth_date'    => $this->xmlValue($item, 'birth_date'),   // may be "0"
				'gender'        => $this->xmlValue($item, 'gender'),
				'notes'         => $this->xmlValue($item, 'notes'),
				'referred_by'   => $this->xmlValue($item, 'referred_by'), // AP field
				'status_id'     => $this->xmlValue($item, 'status_id'),   // AP field
				'signup_date'   => $this->xmlValue($item, 'signup_date'), // AP field (YYYYMMDD)
				'last_update'   => $this->xmlValue($item, 'last_update'), // AP field
				'login'         => $this->xmlValue($item, 'login'),
				'raw_data'      => $raw,
			];
		}

		return [
			'result' => (string) ($xml->result ?? ''),
			'count'  => count($customers),
			'data'   => $customers,
		];
	}


	/**
	 * Create a new staff member in AppointmentPlus.
	 * Returns the new employee_id assigned by AP, or null on failure.
	 */
	public function addStaff(array $data): ?string
	{
		$payload = array_merge([
			'response_type' => 'xml',
			'c_id'          => $this->getDefaultCId(),
		], $data);

		$response = $this->request()
			->asForm()
			->post('Staff/CreateStaff', $payload)
			->throw();

		$xml = $this->parseXml($response->body());

		if ($xml === false) {
			throw new \RuntimeException('AppointmentPlus returned invalid XML for AddStaff.');
		}

		// Check for result = fail
		$result = strtolower(trim((string) ($xml->result ?? '')));
		if ($result === 'fail') {
			$errors = [];
			if (isset($xml->errors->error)) {
				foreach ($xml->errors->error as $err) {
					$errors[] = (string) $err;
				}
			}
			throw new \RuntimeException(
				'AppointmentPlus AddStaff failed: ' . implode('; ', $errors)
			);
		}

		// Extract new employee_id from response
		$employeeId = (string) (
			$xml->data->staff->employee_id
			?? $xml->data->employee_id
			?? $xml->employee_id
			?? ''
		);

		return $employeeId !== '' ? $employeeId : null;
	}

	/**
	 * Update an existing staff member in AppointmentPlus.
	 */
	public function updateStaff(string|int $employeeId, array $data): bool
	{
		$payload = array_merge([
			'response_type' => 'xml',
			'c_id'          => $this->getDefaultCId(),
			'employee_id'   => $employeeId,
		], $data);

		$response = $this->request()
			->asForm()
			->post('Staff/UpdateStaff', $payload)
			->throw();

		$xml = $this->parseXml($response->body());

		if ($xml === false) {
			throw new \RuntimeException('AppointmentPlus returned invalid XML for UpdateStaff.');
		}

		$result = strtolower(trim((string) ($xml->result ?? '')));
		if ($result === 'fail') {
			$errors = [];
			if (isset($xml->errors->error)) {
				foreach ($xml->errors->error as $err) {
					$errors[] = (string) $err;
				}
			}
			throw new \RuntimeException(
				'AppointmentPlus UpdateStaff failed: ' . implode('; ', $errors)
			);
		}

		return true;
	}

	public function getStaffSchedule( string|int $employeeId, string|int $cId, ?int $weekday = null ): array 
	{ 
		$filters = [ 'response_type' => 'xml', 'employee_id' => $employeeId, 'c_id' => $cId, ];
		if ($weekday !== null) 
		{ 
			$filters['weekday'] = $weekday; 
		} 
		$response = $this->request() 
					->asForm() 
					->post('Staff/GetSchedules', $filters) 
					->throw(); 
		return [ 
				'status' => $response->status(), 
				'content_type' => $response->header('Content-Type'), 
				'body' => $response->body(), 
				]; 
	}

	public function getOpenDates( string|int $employeeId, string|int $cId, string $startDate, int $numDays ): array {
		$data = [
			'response_type' => 'xml',
			'employee_id' => $employeeId,
			'c_id' => $cId,
			'start_date' => $startDate,
			'num_days' => $numDays,
		];

		$response = $this->request()
			->asForm()
			->post('Staff/GetOpenDates', $data)
			->throw();

		return [
			'status' => $response->status(),
			'content_type' => $response->header('Content-Type'),
			'body' => $response->body(),
		];
	}


	public function getOpenSlots(
    ?string $startDate = null,
    ?int $numDays = null,
    string|int|null $locationId = null,
    string|int|null $employeeId = null,
    string|int|null $serviceId = null,
    string|int|null $roomId = null,
    ?string $addons = null,
    ?int $numSlots = null,
    ?string $showDuplicates = null,
    ?string $limitStartTime = null,
    ?string $limitEndTime = null
): array {
    $data = [
        'response_type' => 'xml',
    ];

    if ($startDate !== null) {
        $data['start_date'] = $startDate;
    }

    if ($numDays !== null) {
        $data['num_days'] = $numDays;
    }

    if ($locationId !== null) {
        $data['location_id'] = $locationId;
    }

    if ($employeeId !== null) {
        $data['employee_id'] = $employeeId;
    }

    if ($serviceId !== null) {
        $data['service_id'] = $serviceId;
    }

    if ($roomId !== null) {
        $data['room_id'] = $roomId;
    }

    if ($addons !== null) {
        $data['addons'] = $addons;
    }

    if ($numSlots !== null) {
        $data['num_slots'] = $numSlots;
    }

    if ($showDuplicates !== null) {
        $data['show_duplicates'] = $showDuplicates;
    }

    if ($limitStartTime !== null) {
        $data['limit_start_time'] = $limitStartTime;
    }

    if ($limitEndTime !== null) {
        $data['limit_end_time'] = $limitEndTime;
    }

    $response = $this->request()
        ->asForm()
        ->post('Appointments/GetOpenSlots', $data)
        ->throw();

    $xml = $this->parseXml($response->body());

    if ($xml === false) {
        throw new \RuntimeException(
            'AppointmentPlus returned invalid open slots XML.'
        );
    }

    $slots = [];

    foreach ($xml->data->slot ?? [] as $item) {
        $slots[] = $this->openSlotXmlToArray($item);
    }

    return [
        'status' => $response->status(),
        'content_type' => $response->header('Content-Type'),

        'resource' => (string) ($xml->resource ?? ''),
        'action' => (string) ($xml->action ?? ''),
        'request' => (string) ($xml->request ?? ''),
        'result' => (string) ($xml->result ?? ''),

        'count' => count($slots),

        'errors' => [],

        'data' => $slots,
    ];
}


	private function openSlotXmlToArray( \SimpleXMLElement $item): array {
		$data = [];

		foreach ($item->children() as $child) {
			$key = $child->getName();

			$value = trim((string) $child);

			$data[$key] = $value === ''
				? null
				: $value;
		}

		return $data;
	}


	public function getAppointments( string $startDate, string $endDate, array $filters = []): array {
		$cleanStart = str_replace('-', '', $startDate);
		$cleanEnd   = str_replace('-', '', $endDate);

		$data = array_merge([
			'response_type' => 'xml',
			'c_id'          => $this->getDefaultCId(),
			'start_date'    => $cleanStart,
			'end_date'      => $cleanEnd,
		], $filters);

		$response = $this->request()
			->asForm()
			->post('Appointments/GetAppointments', $data)
			->throw();

		$xml = $this->parseXml($response->body());

		if ($xml === false) {
			throw new \RuntimeException(
				'AppointmentPlus returned invalid appointment XML.'
			);
		}

		$appointments = [];

		foreach ($xml->data->appointment ?? [] as $item) {
			$appointments[] = $this->appointmentXmlToArray(
				$item
			);
		}

		return [
			'status' => $response->status(),

			'content_type' => $response->header(
				'Content-Type'
			),

			'resource' => (string) ($xml->resource ?? ''),

			'action' => (string) ($xml->action ?? ''),

			'request' => (string) ($xml->request ?? ''),

			'result' => (string) ($xml->result ?? ''),

			'count' => count($appointments),

			'errors' => [],

			'data' => $appointments,
		];
	}



	public function getCustomerByEmail(string $email, string|int|null $cId = null): ?array
	{
		$email = strtolower(trim($email));
		$cId = (string) ($cId ?: $this->getDefaultCId());

		$response = $this->request()
			->asForm()
			->post('Customers/GetCustomers', [
				'response_type' => 'xml',
				'c_id' => $cId,
				'email' => $email,
			]);

		$xml = $this->parseXml($response->body());
		if (!$xml || !isset($xml->data->customer)) {
			return null;
		}

		$cust = $xml->data->customer;
		$customerId = (string) ($cust->customer_id ?? '');

		return $customerId ? [
			'customer_id' => $customerId,
			'email'       => (string) ($cust->email ?? $email),
			'first_name'  => (string) ($cust->first_name ?? ''),
			'last_name'   => (string) ($cust->last_name ?? ''),
		] : null;
	}

	public function createCustomer(array $data): string
	{
		$payload = array_merge([
			'response_type' => 'xml',
			'c_id'          => $this->getDefaultCId(),
		], $data);

		if (!empty($payload['email'])) {
			$payload['email'] = strtolower(trim($payload['email']));
		}

		$response = $this->request()
			->asForm()
			->post('Customers/CreateCustomers', $payload);

		$xml = $this->parseXml($response->body());
		if (!$xml) {
			throw new \RuntimeException('Failed to parse XML from CreateCustomers');
		}

		$customerId = (string) ($xml->data->customer->customer_id ?? '');
		if (!$customerId) {
			$err = (string) ($xml->errors->error ?? 'Unknown error creating customer');
			throw new \RuntimeException('AppointmentPlus CreateCustomer failed: ' . $err);
		}

		return $customerId;
	}

	public function findOrCreateCustomer(
		string $email,
		string $firstName,
		string $lastName,
		?string $phone = null,
		string|int|null $cId = null
	): string {
		$email = strtolower(trim($email));
		$cId = (string) ($cId ?: $this->getDefaultCId());

		$existing = $this->getCustomerByEmail($email, $cId);
		if ($existing && !empty($existing['customer_id'])) {
			return $existing['customer_id'];
		}

		return $this->createCustomer([
			'c_id'       => $cId,
			'first_name' => $firstName,
			'last_name'  => $lastName,
			'email'      => $email,
			'cell_phone' => $phone,
		]);
	}

	public function createAppointment(array $data): array {
		$payload = array_merge([
			'response_type' => 'xml',
		], $data);

		$response = $this->request()
			->asForm()
			->post('Appointments/CreateAppointments', $payload);

		$xml = $this->parseXml($response->body());

		if ($xml === false) {
			throw new \RuntimeException('AppointmentPlus returned invalid XML on create appointment.');
		}

		$resultStatus = (string) ($xml->result ?? '');
		if ($resultStatus === 'fail') {
			$errors = [];
			if (isset($xml->errors->error)) {
				foreach ($xml->errors->error as $err) {
					$errors[] = (string) $err;
				}
			}
			throw new \RuntimeException('AppointmentPlus booking rejected: ' . implode('; ', $errors));
		}

		$apptData = [];
		if (isset($xml->data->appointment)) {
			$apptData = $this->appointmentXmlToArray($xml->data->appointment);
		}

		$apptId = (string) ($xml->data->appointment->id ?? $xml->data->appointment->appt_id ?? $xml->data->appt_id ?? '');

		return [
			'status'  => $response->status(),
			'result'  => $resultStatus,
			'appt_id' => $apptId,
			'data'    => $apptData,
			'raw'     => $response->body(),
		];
	}

	private function appointmentXmlToArray( \SimpleXMLElement $item ): array {
		$data = [];

		foreach ($item->children() as $child) {
			$key = $child->getName();

			$value = trim(
				(string) $child
			);

			if ($key === 'time_zone') {
				$data[$key] = [
					'ianaTimeZone' => $this->xmlValue(
						$child,
						'ianaTimeZone'
					),

					'utcOffset' => $this->xmlValue(
						$child,
						'utcOffset'
					),

					'abbreviation' => $this->xmlValue(
						$child,
						'abbreviation'
					),
				];

				continue;
			}

			$data[$key] = $value === ''
				? null
				: $value;
		}

		return $data;
	}
}