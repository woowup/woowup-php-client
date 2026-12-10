<?php
namespace WoowUp\Endpoints;

use WoowUp\Cleansers\EmailCleanser;

/**
 *
 */
class Users extends Endpoint
{
    const INVALID_EMAIL = EmailCleanser::INVALID_EMAIL;

    // GET /users/realtime-search answers at most this many per page, whatever limit it is sent.
    protected const REALTIME_SEARCH_MAX_LIMIT = 100;

    protected const TELEPHONE_CLEANED = 'telephone_cleaned';
    protected const TELEPHONE_REJECTED = 'telephone_rejected';
    protected const TELEPHONE_VALIDATED = 'telephone_validated';
    protected const EMAIL_CLEANED = 'email_cleaned';
    protected const EMAIL_REJECTED = 'email_rejected';
    protected const EMAIL_VALIDATED = 'email_validated';

    public function __construct($host, $apikey, \GuzzleHttp\ClientInterface $http = null)
    {
        parent::__construct($host, $apikey, $http);

        $this->enableSanitization = true;
        $this->sanitizationCallables = [
            [
                'path' => ['street'],
                'callable' => fn($v) => $this->cleanser->street->truncate($v),
            ],
            [
                'path' => ['postcode'],
                'callable' => fn($v) => $this->cleanser->postcode->truncate($v),
            ],
            [
                'path' => ['gender'],
                'callable' => fn($v) => $this->cleanser->gender->sanitize($v),
            ],
            [
                'path' => ['birthdate'],
                'callable' => fn($v) => $this->cleanser->birthdate->sanitize($v),
            ],
        ];
    }

    public function update($serviceUid, $user)
    {
        $response = $this->put($this->host . '/users/' . $this->encode($serviceUid), $user);

        return $response->getStatusCode() == Endpoint::HTTP_OK || $response->getStatusCode() == Endpoint::HTTP_CREATED;
    }

    public function updateAsync($user) // should not be used
    {
        return $this->put($this->host.'/users/'.$this->encode($user['service_uid']), $user);
    }

    public function create($user)
    {
        $response = $this->post($this->host . '/users', $user);

        return $response->getStatusCode() == Endpoint::HTTP_OK || $response->getStatusCode() == Endpoint::HTTP_CREATED;
    }

    public function exist($serviceUid)
    {
        $response = $this->get($this->host . '/users/' . $this->encode($serviceUid) . '/exist', []);

        if ($response->getStatusCode() == Endpoint::HTTP_OK) {
            $data = json_decode($response->getBody());

            return isset($data->payload) && isset($data->payload->exist) && $data->payload->exist;
        }

        return false;
    }

    protected function encode($uid)
    {
        return urlencode(base64_encode($uid));
    }

    public function find($serviceUid)
    {
        $response = $this->get($this->host . '/users/' . $this->encode($serviceUid), []);

        if ($response->getStatusCode() == Endpoint::HTTP_OK) {
            $data = json_decode($response->getBody());

            if (isset($data->payload)) {
                return $data->payload;
            }
        }

        return false;
    }

    /**
     * Looks a customer up by its userapp_id, which the API takes as is: a numeric id in
     * GET /users/{id} is the userapp_id, anything else is decoded as a base64 service_uid. A
     * customer that does not exist or was deleted answers 404, which is thrown like in find(). An id
     * that is not a positive integer is refused here, because GET /users/0 would answer that same 404 and a
     * caller checking that a customer is gone would take it as proof.
     *
     * @return object|false
     */
    public function findByUserAppId($userAppId)
    {
        if (!ctype_digit((string) $userAppId) || (int) $userAppId <= 0) {
            throw new \InvalidArgumentException("Invalid userapp_id: '$userAppId'");
        }

        $response = $this->get($this->host . '/users/' . (int) $userAppId, []);

        if ($response->getStatusCode() == Endpoint::HTTP_OK) {
            $data = json_decode($response->getBody());

            if (isset($data->payload)) {
                return $data->payload;
            }
        }

        return false;
    }

    /**
     * The first page of live customers matching a search (search() hits GET /users, which answers
     * 410). The API matches the start of first and last name, email, service_uid, telephone and
     * document, with no ORDER BY: callers looking for one exact value have to filter the result, and
     * a full page cannot be paged through without skipping rows. A limit above what the API returns
     * is refused, since the capped page would look complete to a caller checking for a full one. So
     * are '' and '0', which the API skips with an empty page that would read as no match, and blanks.
     *
     * @return array|false
     */
    public function realtimeSearch($search, $limit = 25)
    {
        if (trim((string) $search) === '' || (string) $search === '0') {
            throw new \InvalidArgumentException("realtime-search needs a search the API runs, got '$search'");
        }

        if ($limit < 1 || $limit > self::REALTIME_SEARCH_MAX_LIMIT) {
            throw new \InvalidArgumentException("realtime-search takes a limit from 1 to " . self::REALTIME_SEARCH_MAX_LIMIT . ", got $limit");
        }

        $response = $this->get($this->host . '/users/realtime-search', [
            'search' => $search,
            'limit'  => $limit,
        ]);

        if ($response->getStatusCode() == Endpoint::HTTP_OK) {
            $data = json_decode($response->getBody());

            if (isset($data->payload)) {
                return $data->payload;
            }
        }

        return false;
    }

    public function removeTags($userAppId, $tags)
    {
        if (is_array($tags)) {
            $tags = implode(',', $tags);
        }

        $params = [
            'remove_tags' => $tags
        ];

        $response = $this->put($this->host . '/users/' . $userAppId, $params);

        return $response->getStatusCode() == Endpoint::HTTP_OK;
    }

    public function search($page = 0, $limit = 25, $search = '', $include = [], $exclude = [], $segmentId = '')
    {
        $response = $this->get($this->host . '/users/', [
            'page'    => $page,
            'limit'   => $limit,
            'search'  => $search,
            'include' => json_encode($include),
            'exclude' => json_encode($exclude),
            'segment_id' => $segmentId,
        ]);

        if ($response->getStatusCode() == Endpoint::HTTP_OK) {
            $data = json_decode($response->getBody());

            if (isset($data->payload)) {
                return $data->payload;
            }
        }

        return false;
    }

    public function getUserTransactions($serviceUid, $concept = '')
    {
        $response = $this->get($this->host . '/users/' . $this->encode($serviceUid) . '/transactions/', [
            'concept' => $concept,
        ]);

        if ($response->getStatusCode() == Endpoint::HTTP_OK) {
            $data = json_decode($response->getBody());

            if (isset($data->payload)) {
                return $data->payload;
            }
        }

        return false;
    }

    public function addPoints($serviceUid, $concept, $points, $description)
    {
        $response = $this->post($this->host . '/users/' . $this->encode($serviceUid) . '/points', [
            'concept'     => $concept,
            'points'      => $points,
            'description' => $description,
        ]);

        return $response->getStatusCode() == Endpoint::HTTP_OK || $response->getStatusCode() == Endpoint::HTTP_CREATED;
    }

    protected function cleanTelephone($data){
        $originalTelephone = $data['telephone'] ?? null;

        if (!$originalTelephone) {
            return $data;
        }

        if ($this->cleanser->telephone->hasApiRejectedPatterns($originalTelephone)) {
            unset($data['telephone']);
            return $data;
        }

        $sanitizedTelephone = $this->cleanser->telephone->sanitize($originalTelephone);

        if ($sanitizedTelephone === false) {
            $data['tags'] = $this->cleanser->tags->addTag($data['tags'] ?? '', self::TELEPHONE_REJECTED);
            $data['tags'] = $this->cleanser->tags->removeTag($data['tags'] ?? '', self::TELEPHONE_CLEANED);
            $data['tags'] = $this->cleanser->tags->removeTag($data['tags'] ?? '', self::TELEPHONE_VALIDATED);

            $data['whatsapp_enabled'] = 'disabled';
            $data['whatsapp_enabled_reason'] = 'other';
            $data['sms_enabled'] = 'disabled';
            $data['sms_enabled_reason'] = 'other';
            return $data;
        }

        $data['tags'] = $this->cleanser->tags->addTag($data['tags'] ?? '', self::TELEPHONE_VALIDATED);
        $data['tags'] = $this->cleanser->tags->removeTag($data['tags'] ?? '', self::TELEPHONE_REJECTED);

        if ($originalTelephone !== $sanitizedTelephone) {
            $data['telephone'] = $sanitizedTelephone;
            $data['tags'] = $this->cleanser->tags->addTag($data['tags'] ?? '', self::TELEPHONE_CLEANED);
        } else {
            $data['tags'] = $this->cleanser->tags->removeTag($data['tags'] ?? '', self::TELEPHONE_CLEANED);
        }

        return $data;
    }

    protected function cleanEmail($data)
    {
        $originalEmail = $data['email'] ?? null;

        if (!$originalEmail) {
            return $data;
        }

        $sanitizedEmail = $this->cleanser->email->sanitize($originalEmail);

        if ($sanitizedEmail === false || $sanitizedEmail === self::INVALID_EMAIL) {
            $data['tags'] = $this->cleanser->tags->addTag($data['tags'] ?? '', self::EMAIL_REJECTED);
            $data['tags'] = $this->cleanser->tags->removeTag($data['tags'] ?? '', self::EMAIL_CLEANED);
            $data['tags'] = $this->cleanser->tags->removeTag($data['tags'] ?? '', self::EMAIL_VALIDATED);

            $data['mailing_enabled'] = 'disabled';
            $data['mailing_enabled_reason'] = 'other';

            if ($sanitizedEmail === self::INVALID_EMAIL) {
                $data['email'] = EmailCleanser::noemailFor($data['document'] ?? null, $data['service_uid'] ?? null, $data['telephone'] ?? null);
            }

            return $data;
        }

        $data['tags'] = $this->cleanser->tags->addTag($data['tags'] ?? '', self::EMAIL_VALIDATED);
        $data['tags'] = $this->cleanser->tags->removeTag($data['tags'] ?? '', self::EMAIL_REJECTED);

        if ($originalEmail !== $sanitizedEmail) {
            $data['email'] = $sanitizedEmail;
            $data['tags'] = $this->cleanser->tags->addTag($data['tags'] ?? '', self::EMAIL_CLEANED);
        } else {
            $data['tags'] = $this->cleanser->tags->removeTag($data['tags'] ?? '', self::EMAIL_CLEANED);
        }

        return $data;
    }
}
