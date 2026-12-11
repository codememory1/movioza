<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Download\Aria2;

use Random\RandomException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use UnexpectedValueException;

readonly class Aria2RpcClient
{
    public function __construct(
        private HttpClientInterface $client,
        private RpcRequestIdGeneratorInterface $requestIdGenerator,
        private string $endpoint,
        private string $secret
    ) {
    }

    /**
     * @param list<string> $uris
     * @param array<string, mixed> $options
     *
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function addUri(array $uris, array $options = []): mixed
    {
        return $this->request('aria2.addUri', [
            $uris,
            (object) $options,
        ]);
    }

    /**
     * Reads a local torrent file and submits its Base64-encoded contents to aria2.
     *
     * @param string $torrent Local filesystem path to a .torrent file.
     * @param array<string, mixed> $options
     * @throws RuntimeException When the local file cannot be read or aria2 reports an RPC error.
     * @throws UnexpectedValueException When the RPC response is malformed.
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function addTorrent(string $torrent, array $options = []): mixed
    {
        $content = @file_get_contents($torrent);

        if ($content === false) {
            throw new RuntimeException(sprintf('Cannot read torrent file "%s".', $torrent));
        }

        return $this->request('aria2.addTorrent', [
            base64_encode($content),
            [],
            (object) $options,
        ]);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function tellStatus(string $gid): Aria2TaskStatus
    {
        $result = $this->request('aria2.tellStatus', [$gid]);

        if (!is_array($result)) {
            throw new UnexpectedValueException('Expected an object from aria2.tellStatus.');
        }

        return Aria2TaskStatus::fromArray($result);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function remove(string $gid): void
    {
        $this->request('aria2.remove', [$gid]);
    }

    /**
     * Executes an aria2 JSON-RPC request and validates its response envelope.
     *
     * @param list<mixed> $params Positional method arguments before authentication is prepended.
     * @throws RuntimeException When aria2 returns an RPC error.
     * @throws UnexpectedValueException When the response ID or result envelope is invalid.
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    private function request(string $method, array $params): mixed
    {
        // aria2 expects the optional authentication token before all method arguments.
        if (trim($this->secret) !== '') {
            array_unshift($params, sprintf('token:%s', $this->secret));
        }

        $requestId = $this->requestIdGenerator->generate();
        $response = $this->client->request(Request::METHOD_POST, $this->endpoint, [
            'json' => [
                'jsonrpc' => '2.0',
                'id' => $requestId,
                'method' => $method,
                'params' => $params,
            ],
            'max_duration' => 30,
        ])->toArray();

        $responseId = $response['id'] ?? null;

        if ($responseId !== $requestId) {
            throw new UnexpectedValueException('Unexpected aria2 response ID.');
        }

        if (isset($response['error'])) {
            $errorMessage = $response['error']['message'] ?? 'Unknown error';
            $errorCode = (int) ($response['error']['code'] ?? 0);

            throw new RuntimeException(sprintf('aria2 RPC %s failed: %s', $method, $errorMessage), $errorCode);
        }

        if (!array_key_exists('result', $response)) {
            throw new UnexpectedValueException('Missing result in aria2 response.');
        }

        return $response['result'];
    }
}
