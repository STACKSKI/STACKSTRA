<?php

namespace Stackstra\Tests\Curl;

use PHPUnit\Framework\Attributes\CoversClass;
use Stackstra\Curl\Curl;
use Stackstra\Curl\CurlEventArguments;
use Stackstra\Curl\CurlEvents;
use Stackstra\Curl\CurlOptions;
use Stackstra\Curl\CurlResponse;
use Stackstra\Curl\CurlTask;
use Stackstra\Exceptions\StackstraException;
use Stackstra\Tests\TestCase;

/**
 * Curl::query() over real HTTP on a loopback socket, served by LocalHttpServer inside the test process.
 */
#[CoversClass(Curl::class)]
#[CoversClass(CurlResponse::class)]
#[CoversClass(CurlTask::class)]
class CurlHttpTest extends TestCase
{
	private LocalHttpServer $server;

	protected function setUp(): void
	{
		parent::setUp();

		$this->server = new LocalHttpServer(function (array $request)
		{
			return match ($request['path'])
			{
				'/echo'    => LocalHttpServer::response(200, json_encode($request)),
				'/partial' => "HTTP/1.1 200 Test\r\nContent-Length: 100\r\nConnection: close\r\n\r\nab",
				default    => LocalHttpServer::response((int) ($request['query']['code'] ?? 200), (string) ($request['query']['body'] ?? '')),
			};
		});
	}

	private function query(array $tasks, array $options = [], ?CurlEvents $events = null): array
	{
		$curl = new Curl($options);

		foreach ($tasks as $task)
		{
			$curl->add($task);
		}

		$responses = [];

		foreach ($curl->query($events)->get() as $response)
		{
			$responses[$response->id] = $response;
		}

		return $responses;
	}

	public function testResponses(): void
	{
		$responses = $this->query([
			$this->server->task('/', ['body' => 'A'], 'a'),
			$this->server->task('/', ['code' => 404], 'b'),
		], [CurlOptions::OPTION_THREADS => 2]);

		$this->assertSame(200, $responses['a']->http_code);
		$this->assertSame('A', $responses['a']->content);
		$this->assertTrue($responses['a']->isOK());

		$this->assertSame(404, $responses['b']->http_code);
		$this->assertFalse($responses['b']->isOK());
	}

	public function testRetriesEveryFailureByDefault(): void
	{
		$responses = $this->query([$this->server->task('/', ['code' => 404], 'a')], [CurlOptions::OPTION_MAX_ATTEMPTS => 3]);

		$this->assertSame(3, $responses['a']->attempts);
		$this->assertCount(3, $this->server->requests);
	}

	public function testRetryHttpCodesNarrowsRetries(): void
	{
		$responses = $this->query([
			$this->server->task('/', ['code' => 404], 'not-found'),
			$this->server->task('/', ['code' => 503], 'unavailable'),
		], [CurlOptions::OPTION_MAX_ATTEMPTS => 3, CurlOptions::OPTION_RETRY_HTTP_CODES => [503]]);

		$this->assertSame(1, $responses['not-found']->attempts);
		$this->assertSame(3, $responses['unavailable']->attempts);
	}

	public function testPartialTransferIsAFailure(): void
	{
		$errors = 0;

		$events = (new CurlEvents())->setOnError(function () use (&$errors) { $errors++; });

		$responses = $this->query([$this->server->task('/partial', id: 'a')], [CurlOptions::OPTION_MAX_ATTEMPTS => 2], $events);

		$response = $responses['a'];

		$this->assertSame(200, $response->http_code);
		$this->assertSame(CURLE_PARTIAL_FILE, $response->error_code);
		$this->assertFalse($response->isOK());
		$this->assertSame(2, $response->attempts);
		$this->assertSame(1, $errors);

		$this->expectException(StackstraException::class);

		$response->assertOK();
	}

	public function testAbortKeepsTheTriggeringResponse(): void
	{
		$events = (new CurlEvents())->setOnComplete(fn(CurlEventArguments $arguments) => $arguments->task->id !== 'b');

		$responses = $this->query([
			$this->server->task('/', id: 'a'),
			$this->server->task('/', id: 'b'),
			$this->server->task('/', id: 'c'),
		], events: $events);

		$this->assertSame(['a', 'b'], array_keys($responses));
		$this->assertCount(2, $this->server->requests);
	}

	public function testHeadersJsonAndPutReachTheServer(): void
	{
		$task = $this->server->task('/echo', id: 'json');

		$task->setHeader(['Authorization' => 'Bearer X']);
		$task->setJson(['a' => 1]);
		$task->setHeader(['content-type' => 'application/vnd.test+json']);

		$put = $this->server->task('/echo', id: 'put');

		$put->setPut('hello');

		$responses = $this->query([$task, $put], [CurlOptions::OPTION_THREADS => 2]);

		$json = $responses['json']->decodeJSON(true);

		$this->assertSame('POST', $json['method']);
		$this->assertSame('{"a":1}', $json['body']);
		$this->assertSame('Bearer X', $json['headers']['authorization']);
		$this->assertSame('application/vnd.test+json', $json['headers']['content-type']);

		$echo = $responses['put']->decodeJSON(true);

		$this->assertSame('PUT', $echo['method']);
		$this->assertSame('hello', $echo['body']);
	}

	public function testProgress(): void
	{
		$this->expectOutputRegex('/\(2\/2\) \[#+\] 100\.00%/');

		$this->query([$this->server->task(id: 'a'), $this->server->task(id: 'b')], [CurlOptions::OPTION_PROGRESS => true]);
	}
}
