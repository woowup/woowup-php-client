<?php
namespace WoowUp\Endpoints;

/**
 *
 */
class Account extends Endpoint
{
    /** @var string|null|false false until GET /account is read */
    private $country = false;

    public function __construct($host, $apikey, \GuzzleHttp\ClientInterface $http = null)
    {
        parent::__construct($host, $apikey, $http);
    }

    public function customAttributes()
    {
        $response = $this->get($this->host . '/account/custom-attributes', []);

        if ($response->getStatusCode() == Endpoint::HTTP_OK) {
        	$data = json_decode($response->getBody());

        	return $data->payload;
        }
    }

    /**
     * Identifiers enabled in the account's multi-id, as GET /account returns them in
     * `payload.multidentificator_settings`: one key per enabled identifier (document, email,
     * telephone, service_uid) with its type, e.g. ['document' => ['type' => 'hard'], ...].
     * Disabled identifiers are not in the object.
     *
     * Never throws: returns null when the settings cannot be read (the request fails, the status
     * is not 200, or the payload has no non-empty `multidentificator_settings` object), so the
     * caller can tell "unknown" apart from a real configuration.
     *
     * @return array|null
     */
    public function multidentificatorSettings()
    {
        try {
            $payload = $this->accountPayload();
        } catch (\Throwable $e) {
            return null;
        }

        $settings = $payload['multidentificator_settings'] ?? null;

        return is_array($settings) && !empty($settings) ? $settings : null;
    }

    /**
     * Throws when GET /account cannot be read: a run that went on without the country would send the
     * same telephone in another format, so the caller decides. Only an answer is kept.
     */
    public function country(): ?string
    {
        if ($this->country !== false) {
            return $this->country;
        }

        $payload = $this->accountPayload();
        if ($payload === null) {
            throw new \RuntimeException('GET /account did not answer with a payload');
        }

        $country = $payload['country'] ?? null;

        return $this->country = is_string($country) && preg_match('/^[A-Z]{3}$/', $country) ? $country : null;
    }

    private function accountPayload(): ?array
    {
        $response = $this->get($this->host . '/account', []);

        if ($response->getStatusCode() != Endpoint::HTTP_OK) {
            return null;
        }

        $data = json_decode((string) $response->getBody(), true);

        return isset($data['payload']) && is_array($data['payload']) ? $data['payload'] : null;
    }
}
