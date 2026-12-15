<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Download\Aria2;

use Movioza\MediaProcessing\Infrastructure\Download\Aria2\Aria2RpcClient;
use Movioza\MediaProcessing\Infrastructure\Download\Aria2\RandomRpcRequestIdGenerator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use UnexpectedValueException;

final class Aria2RpcClientTest extends TestCase
{
    private const string ENDPOINT = 'http://aria2.movioza.loc:6880/jsonrpc';
    private const string SECRET = 'aria2_secret';

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function addUriCreateCorrectRequest(): void
    {
        $uris = ['https://example.com', 'https://example.com/bar'];

        $this
            ->createRpcClientExpectingRequest('aria2.addUri', [
                $uris,
                new stdClass()
            ])
            ->addUri($uris);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function addUriCreateCorrectRequestWithOptions(): void
    {
        $uris = ['https://example.com', 'https://example.com/bar'];

        $this
            ->createRpcClientExpectingRequest('aria2.addUri', [
                $uris,
                (object) ['dir' => '/test']
            ])
            ->addUri($uris, ['dir' => '/test']);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function addUriThrowsExceptionIfResponseIdNotEqualsRequestId(): void
    {
        $this
            ->createRpcClientWithMismatchedResponseId()
            ->addUri(['https://example.com', 'https://example.com/bar']);
    }

    /**
     * @return void
     * @throws ClientExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws RandomException
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     */
    #[Test]
    public function addUriThrowsExceptionIfIsResultKeyMissingInResponse(): void
    {
        $this
            ->createRpcClientWithMissingResultKey()
            ->addUri(['https://example.com', 'https://example.com/bar']);
    }

    /**
     * @return void
     * @throws ClientExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws RandomException
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     */
    #[Test]
    public function addUriThrowsExceptionIfAria2Error(): void
    {
        $uris = ['https://example.com', 'https://example.com/bar'];

        $this
            ->createRpcClientWithError('aria2.addUri', [
                $uris,
                new stdClass()
            ], 'uri is required', 100)
            ->addUri($uris);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function addTorrentCreateCorrectRequest(): void
    {
        $torrentFileContent = "torrent\x00\xFF";
        $torrentFile = tmpfile();

        self::assertIsResource($torrentFile);

        try {
            self::assertSame(strlen($torrentFileContent), fwrite($torrentFile, $torrentFileContent));
            self::assertTrue(fflush($torrentFile));

            $metadata = stream_get_meta_data($torrentFile);

            self::assertArrayHasKey('uri', $metadata);

            $this
                ->createRpcClientExpectingRequest('aria2.addTorrent', [
                    base64_encode($torrentFileContent),
                    [],
                    new stdClass()
                ])
                ->addTorrent($metadata['uri']);
        } finally {
            fclose($torrentFile);
        }
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function addTorrentCreateCorrectRequestWithOptions(): void
    {
        $torrentFileContent = "torrent\x00\xFF";
        $torrentFile = tmpfile();

        self::assertIsResource($torrentFile);

        try {
            self::assertSame(strlen($torrentFileContent), fwrite($torrentFile, $torrentFileContent));
            self::assertTrue(fflush($torrentFile));

            $metadata = stream_get_meta_data($torrentFile);

            self::assertArrayHasKey('uri', $metadata);

            $this
                ->createRpcClientExpectingRequest('aria2.addTorrent', [
                    base64_encode($torrentFileContent),
                    [],
                    (object) ['dir' => '/test']
                ])
                ->addTorrent($metadata['uri'], ['dir' => '/test']);
        } finally {
            fclose($torrentFile);
        }
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function addTorrentThrowsExceptionIfCannotReadTorrentFile(): void
    {
        self::expectException(RuntimeException::class);
        self::expectExceptionMessage('Cannot read torrent file "/tmp/movie.torrent".');

        new Aria2RpcClient(
            $this->createStub(HttpClientInterface::class),
            $this->createStub(RandomRpcRequestIdGenerator::class),
            self::ENDPOINT,
            self::SECRET
        )->addTorrent('/tmp/movie.torrent');
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function addTorrentThrowsExceptionIfResponseIdNotEqualsRequestId(): void
    {
        $torrentFileContent = "torrent\x00\xFF";
        $torrentFile = tmpfile();

        self::assertIsResource($torrentFile);

        try {
            self::assertSame(strlen($torrentFileContent), fwrite($torrentFile, $torrentFileContent));
            self::assertTrue(fflush($torrentFile));

            $metadata = stream_get_meta_data($torrentFile);

            self::assertArrayHasKey('uri', $metadata);

            $this
                ->createRpcClientWithMismatchedResponseId()
                ->addTorrent($metadata['uri'], ['dir' => '/test']);
        } finally {
            fclose($torrentFile);
        }
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function addTorrentThrowsExceptionIfIsResultKeyMissingInResponse(): void
    {
        $torrentFileContent = "torrent\x00\xFF";
        $torrentFile = tmpfile();

        self::assertIsResource($torrentFile);

        try {
            self::assertSame(strlen($torrentFileContent), fwrite($torrentFile, $torrentFileContent));
            self::assertTrue(fflush($torrentFile));

            $metadata = stream_get_meta_data($torrentFile);

            self::assertArrayHasKey('uri', $metadata);

            $this
                ->createRpcClientWithMissingResultKey()
                ->addTorrent($metadata['uri'], ['dir' => '/test']);
        } finally {
            fclose($torrentFile);
        }
    }

    /**
     * @return void
     * @throws ClientExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws RandomException
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     */
    #[Test]
    public function addTorrentThrowsExceptionIfAria2Error(): void
    {
        $torrentFileContent = "torrent\x00\xFF";
        $torrentFile = tmpfile();

        self::assertIsResource($torrentFile);

        try {
            self::assertSame(strlen($torrentFileContent), fwrite($torrentFile, $torrentFileContent));
            self::assertTrue(fflush($torrentFile));

            $metadata = stream_get_meta_data($torrentFile);

            self::assertArrayHasKey('uri', $metadata);

            $this
                ->createRpcClientWithError('aria2.addTorrent', [
                    base64_encode($torrentFileContent),
                    [],
                    new stdClass(),
                ], 'invalid torrent file', 200)
                ->addTorrent($metadata['uri']);
        } finally {
            fclose($torrentFile);
        }
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function tellStatusCorrectRequest(): void
    {
        $gid = '2662455e938017aa';
        $followedBy = ['2672455e938017aa', '2682455e938017aa'];
        $files = [
            [
                'index' => '1',
                'path' => '/downloads/1/movie.mkv',
                'length' => '2000000000',
                'completedLength' => '1500000000',
                'selected' => 'true',
                'uris' => [],
            ],
            [
                'index' => '2',
                'path' => '/downloads/1/subtitles/en.srt',
                'length' => '24000',
                'completedLength' => '0',
                'selected' => 'false',
                'uris' => [],
            ],
        ];

        $tellStatus = $this
            ->createRpcClientExpectingRequest('aria2.tellStatus', [$gid], [
                'gid' => $gid,
                'completedLength' => 1000,
                'totalLength' => 200_000,
                'downloadSpeed' => 100,
                'status' => 'waiting',
                'followedBy' => $followedBy,
                'files' => $files,
                'seeder' => 'true',
                'errorMessage' => null
            ])
            ->tellStatus($gid);

        self::assertSame($gid, $tellStatus->gid);
        self::assertSame(1000, $tellStatus->completedLength);
        self::assertSame(200_000, $tellStatus->totalLength);
        self::assertSame(100, $tellStatus->downloadSpeed);
        self::assertSame('waiting', $tellStatus->status);
        self::assertSame($followedBy, $tellStatus->followedBy);
        self::assertSame($files, $tellStatus->files);
        self::assertTrue($tellStatus->seeder);
        self::assertNull($tellStatus->errorMessage);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    #[TestWith(data: ['gid'])]
    #[TestWith(data: ['completedLength'])]
    #[TestWith(data: ['totalLength'])]
    #[TestWith(data: ['downloadSpeed'])]
    #[TestWith(data: ['status'])]
    public function tellStatusThrowsExceptionIfMissingRequiredFields(string $expectedKey): void
    {
        $gid = '2662455e938017aa';
        $expectedResult = [
            'gid' => $gid,
            'completedLength' => 1000,
            'totalLength' => 200_000,
            'downloadSpeed' => 100,
            'status' => 'waiting',
            'followedBy' => [],
            'files' => [],
            'seeder' => 'true',
            'errorMessage' => null
        ];

        unset($expectedResult[$expectedKey]);

        self::expectException(UnexpectedValueException::class);
        self::expectExceptionMessage("Missing aria2 status field: \"$expectedKey\".");

        $this
            ->createRpcClientExpectingRequest('aria2.tellStatus', [$gid], $expectedResult)
            ->tellStatus($gid);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function tellStatusThrowsExceptionIfAria2Error(): void
    {
        $gid = '2662455e938017aa';

        $this
            ->createRpcClientWithError('aria2.tellStatus', [$gid], 'invalid gid', 100)
            ->tellStatus($gid);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function removeCreateCorrectRequest(): void
    {
        $gid = '2662455e938017aa';

        $this
            ->createRpcClientExpectingRequest('aria2.remove', [$gid])
            ->remove($gid);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function removeThrowsExceptionIfResponseIdNotEqualsRequestId(): void
    {
        $this
            ->createRpcClientWithMismatchedResponseId()
            ->remove('2662455e938017aa');
    }

    /**
     * @return void
     * @throws ClientExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws RandomException
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     */
    #[Test]
    public function removeThrowsExceptionIfIsResultKeyMissingInResponse(): void
    {
        $this
            ->createRpcClientWithMissingResultKey()
            ->remove('2662455e938017aa');
    }

    /**
     * @return void
     * @throws ClientExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws RandomException
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     */
    #[Test]
    public function removeThrowsExceptionIfAria2Error(): void
    {
        $gid = '2662455e938017aa';

        $this
            ->createRpcClientWithError('aria2.remove', [$gid], 'invalid gid', 100)
            ->remove($gid);
    }

    private function createRpcClientExpectingRequest(string $expectedAria2Method, array $expectedAria2Params, array $expectedResult = []): Aria2RpcClient
    {
        $requestId = '2662455e938017aa';
        $httpClient = $this->createMock(HttpClientInterface::class);
        $requestIdGenerator = $this->createMock(RandomRpcRequestIdGenerator::class);
        $response = $this->createMock(ResponseInterface::class);

        $requestIdGenerator
            ->expects(self::once())
            ->method('generate')
            ->willReturn($requestId);

        $response
            ->expects(self::once())
            ->method('toArray')
            ->willReturn([
                'id' => $requestId,
                'result' => $expectedResult
            ]);

        $httpClient
            ->expects(self::once())
            ->method('request')
            ->with(Request::METHOD_POST, self::ENDPOINT, [
                'json' => [
                    'jsonrpc' => '2.0',
                    'id' => $requestId,
                    'method' => $expectedAria2Method,
                    'params' => [
                        sprintf('token:%s', self::SECRET),
                        ...$expectedAria2Params
                    ]
                ],
                'max_duration' => 30
            ])
            ->willReturn($response);

        return new Aria2RpcClient(
            $httpClient,
            $requestIdGenerator,
            self::ENDPOINT,
            self::SECRET
        );
    }

    private function createRpcClientWithMismatchedResponseId(): Aria2RpcClient
    {
        $requestId = '2662455e938017aa';
        $httpClient = $this->createStub(HttpClientInterface::class);
        $requestIdGenerator = $this->createMock(RandomRpcRequestIdGenerator::class);
        $response = $this->createMock(ResponseInterface::class);

        $requestIdGenerator
            ->expects(self::once())
            ->method('generate')
            ->willReturn($requestId);

        $response
            ->expects(self::once())
            ->method('toArray')
            ->willReturn([
                'id' => 'response id',
                'result' => []
            ]);

        $httpClient
            ->method('request')
            ->willReturn($response);

        self::expectException(UnexpectedValueException::class);
        self::expectExceptionMessage('Unexpected aria2 response ID.');

        return new Aria2RpcClient(
            $httpClient,
            $requestIdGenerator,
            self::ENDPOINT,
            self::SECRET
        );
    }

    private function createRpcClientWithMissingResultKey(): Aria2RpcClient
    {
        $requestId = '2662455e938017aa';
        $httpClient = $this->createStub(HttpClientInterface::class);
        $requestIdGenerator = $this->createMock(RandomRpcRequestIdGenerator::class);
        $response = $this->createMock(ResponseInterface::class);

        $requestIdGenerator
            ->expects(self::once())
            ->method('generate')
            ->willReturn($requestId);

        $response
            ->expects(self::once())
            ->method('toArray')
            ->willReturn([
                'id' => $requestId
            ]);

        $httpClient
            ->method('request')
            ->willReturn($response);

        self::expectException(UnexpectedValueException::class);
        self::expectExceptionMessage('Missing result in aria2 response.');

        return new Aria2RpcClient(
            $httpClient,
            $requestIdGenerator,
            self::ENDPOINT,
            self::SECRET
        );
    }

    private function createRpcClientWithError(
        string $expectedAria2Method,
        array $expectedAria2Params,
        string $expectedErrorMessage,
        int $expectedErrorCode
    ): Aria2RpcClient {
        $requestId = '2662455e938017aa';
        $httpClient = $this->createMock(HttpClientInterface::class);
        $requestIdGenerator = $this->createMock(RandomRpcRequestIdGenerator::class);
        $response = $this->createMock(ResponseInterface::class);

        $requestIdGenerator
            ->expects(self::once())
            ->method('generate')
            ->willReturn($requestId);

        $response
            ->expects(self::once())
            ->method('toArray')
            ->willReturn([
                'id' => $requestId,
                'error' => [
                    'message' => $expectedErrorMessage,
                    'code' => $expectedErrorCode
                ]
            ]);

        $httpClient
            ->expects(self::once())
            ->method('request')
            ->with(Request::METHOD_POST, self::ENDPOINT, [
                'json' => [
                    'jsonrpc' => '2.0',
                    'id' => $requestId,
                    'method' => $expectedAria2Method,
                    'params' => [
                        sprintf('token:%s', self::SECRET),
                        ...$expectedAria2Params
                    ]
                ],
                'max_duration' => 30
            ])
            ->willReturn($response);

        self::expectException(RuntimeException::class);
        self::expectExceptionMessage(sprintf('aria2 RPC %s failed: %s', $expectedAria2Method, $expectedErrorMessage));
        self::expectExceptionCode($expectedErrorCode);

        return new Aria2RpcClient(
            $httpClient,
            $requestIdGenerator,
            self::ENDPOINT,
            self::SECRET
        );
    }
}
