<?php

namespace Ruffzy\YandexWordstat;

use Ruffzy\YandexWordstat\Exception\WordStatException;
use GuzzleHttp\Client as HttpClient;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use \Datetime;

class Client implements LoggerAwareInterface
{
    const API_URL = 'https://api.wordstat.yandex.net/v1/';

    const PERIOD_MONTHLY = 'monthly';
    const PERIOD_WEEKLY = 'weekly';
    const PERIOD_DAILY = 'daily';

    const DEVICES_ALL = 'all';
    const DEVICES_DESKTOP = 'desktop';
    const DEVICES_PHONE = 'phone';
    const DEVICES_TABLET = 'tablet';

    const REGION_TYPE_CITIES = 'cities';
    const REGION_TYPE_REGIONS = 'regions';
    const REGION_TYPE_ALL = 'all';

    use LoggerAwareTrait;

    private ?string $currentToken = null;
    private ?HttpClient $httpClient = null;

    public function __construct(int $timeout = 300, string $api_uri = self::API_URL)
    {
        $this->httpClient = new HttpClient([
            'base_uri' => $api_uri,
            'timeout' => $timeout,
            'verify' => false,
        ]);
    }

    public function getToken()
    {
        return $this->currentToken;
    }

    public function setToken($token)
    {
        $this->currentToken = $token;
    }

    /**
     * Инициализирует вызов к API
     *
     * @param $method
     * @param array $params
     * @return array
     * @throws WordStatException
     */
    private function callApi($method, $params = [])
    {

        $token = $this->getToken();
        if(empty($token)){
            throw new \InvalidArgumentException('No token provided');
        }

        if ($this->logger) {
            $this->logger->info("Wordstat API request {$method}: " . http_build_query($params));
        }
        $request = json_encode($params);
        $response = $this->httpClient->post($method, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
            'body' => $request,
        ]);

        $json = $response->getBody()->getContents();

        if ($this->logger) {
            $headers = $response->getHeaders();
            $headers['http_status'] = $response->getStatusCode();
            $this->logger->info("Wordstat API response {$method}: " . $json, $headers);
        }

        if ($response->getStatusCode() != 200)
            throw new WordStatException('Неверный код ответа от сервера Wordstat при вызове метода ' . $method . ': ' . $response->getStatusCode(), $response->getStatusCode(), $json, $request);

        $result = json_decode($json, true);

        if (empty($result))
            throw new WordStatException('От сервера Wordstat при вызове метода ' . $method . ' пришел пустой ответ', $response->getStatusCode(), $json, $request);

        if (!empty($result['err']))
            throw new WordStatException('От сервера Wordstat при вызове метода ' . $method . ' получена ошибка: ' . $result['err'], $response->getStatusCode(), $json, $request);


        if (!empty($result[0]['err']))
            throw new WordStatException('От сервера Wordstat при вызове метода ' . $method . ' получена ошибка: ' . $result[0]['err'], $response->getStatusCode(), $json, $request);

        return $result;
    }

    public function getDynamics(string $phrase, string $period, DateTime $fromDate, ?DateTime $toDate = null, array $regions = [], ?string $devices = null)
    {
        $params = [];

        if (!strlen(($phrase))){
            throw new \InvalidArgumentException('Phrase is empty');
        }
        if(!in_array($period, [self::PERIOD_DAILY, self::PERIOD_MONTHLY, self::PERIOD_WEEKLY])){
            throw new \InvalidArgumentException('Unknown period value - '.$period);
        }

        $params['period'] = $period;
        $params['phrase'] = $phrase;
        if($period == self::PERIOD_DAILY && $fromDate < (new DateTime("now -60 days"))){
            throw new \InvalidArgumentException('data for '.$period.' period is available only for past 60 days');
        }
        if($period != self::PERIOD_DAILY && $fromDate < (new DateTime("2018-01-01"))){
            throw new \InvalidArgumentException('minimum fromDate is 01.01.2018');
        }
        if($period == self::PERIOD_MONTHLY && $fromDate->format('j') != 1){
            throw new \InvalidArgumentException($period.' period expects fromDate to be first day of month');
        }
        if($period == self::PERIOD_WEEKLY && $fromDate->format('w') != 1){
            throw new \InvalidArgumentException($period.' period expects fromDate to be monday');
        }
        $params['fromDate'] = $fromDate->format('Y-m-d');

        if (isset($toDate)){
            if($period == self::PERIOD_MONTHLY && $toDate->format('j') != $toDate->format('t')){
                throw new \InvalidArgumentException($period.' period expects fromDate to be last day of month');
            }
            if($period == self::PERIOD_WEEKLY && $toDate->format('w') != 0){
                throw new \InvalidArgumentException($period.' period expects toDate to be sunday');
            }
            $params['toDate'] = $toDate->format('Y-m-d');
        }

        if (!empty($regions)){
            $params['regions'] = $regions;
        }

        if (isset($devices)){
            if(!in_array($devices, [self::DEVICES_ALL, self::DEVICES_DESKTOP, self::DEVICES_PHONE, self::DEVICES_TABLET])){
                throw new \InvalidArgumentException('Unknown devices value - '.$devices);
            }
            $params['devices'] = $devices;
        }

        return $this->callApi('dynamics', $params);
    }

    public function getRegionsTree()
    {
        return $this->callApi('getRegionsTree');
    }

    public function getUserInfo()
    {
        return $this->callApi('userInfo');
    }

    public function getRegions(string $phrase, ?string $regionType = null, ?string $devices = null)
    {
        $params = [];

        if (!strlen(($phrase))){
            throw new \InvalidArgumentException('Phrase is empty');
        }

        $params['phrase'] = $phrase;

        if (isset($regionType)){
            if(!in_array($regionType, [self::REGION_TYPE_ALL, self::REGION_TYPE_CITIES, self::REGION_TYPE_REGIONS])){
                throw new \InvalidArgumentException('Unknown regionType value - '.$regionType);
            }
            $params['regionType'] = $regionType;
        }

        if (isset($devices)){
            if(!in_array($devices, [self::DEVICES_ALL, self::DEVICES_DESKTOP, self::DEVICES_PHONE, self::DEVICES_TABLET])){
                throw new \InvalidArgumentException('Unknown devices value - '.$devices);
            }
            $params['devices'] = $devices;
        }

        return $this->callApi('regions', $params);
    }

    public function getTopRequests(string $phrase, ?int $numPhrases = null, array $regions = [], ?string $devices = null)
    {
        $params = [];

        if (!strlen(($phrase))){
            throw new \InvalidArgumentException('Phrase is empty');
        }

        $params['phrase'] = $phrase;

        if (isset($numPhrases)){
            if($numPhrases > 2000 || $numPhrases < 1){
                throw new \InvalidArgumentException('numPhrases should be between 1 and 2000 - '.$numPhrases);
            }
            $params['numPhrases'] = $numPhrases;
        }

        if (!empty($regions)){
            $params['regions'] = $regions;
        }

        if (isset($devices)){
            if(!in_array($devices, [self::DEVICES_ALL, self::DEVICES_DESKTOP, self::DEVICES_PHONE, self::DEVICES_TABLET])){
                throw new \InvalidArgumentException('Unknown devices value - '.$devices);
            }
            $params['devices'] = $devices;
        }

        return $this->callApi('topRequests', $params);
    }
}