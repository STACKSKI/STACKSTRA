<?php

namespace Stackstra\Tests\Curl;

use PHPUnit\Framework\Attributes\CoversClass;
use Stackstra\Curl\Curl;
use Stackstra\Curl\CurlEventArguments;
use Stackstra\Curl\CurlEvents;
use Stackstra\Curl\CurlOptions;
use Stackstra\Curl\CurlTask;
use Stackstra\Filesystem\Directory;
use Stackstra\Tests\TestCase;

/**
 * Runs the real query() loop against local file:// URLs: no network, no servers, no child processes.
 */
#[CoversClass(Curl::class)]
class CurlQueryTest extends TestCase
{
	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();

		$this->dir = sys_get_temp_dir() . '/' . $this->faker->uuid();

		mkdir($this->dir);
	}

	protected function tearDown(): void
	{
		Directory::remove($this->dir, true);
	}

	private function file(string $name, string $content = 'content'): string
	{
		$path = $this->dir . '/' . $name;

		file_put_contents($path, $content);

		return 'file://' . $path;
	}

	public function testThrottleStartsEachTransferWhenItsSlotOpens(): void
	{
		$curl = new Curl([CurlOptions::OPTION_THREADS => 3, CurlOptions::OPTION_THROTTLE_SLOTS => 1, CurlOptions::OPTION_THROTTLE_INTERVAL => 0.05]);

		$tasks    = [];
		$received = [];

		foreach (['a', 'b', 'c'] as $id)
		{
			$tasks[$id] = new CurlTask($this->file("$id.txt"), $id);

			$tasks[$id]->onWrite(function ($handle, string $data) use ($id, &$received)
			{
				$received[$id] ??= microtime(true);

				return strlen($data);
			});

			$curl->add($tasks[$id]);
		}

		$curl->query();

		# each transfer has already received its data before the next one is even started,
		# so the requests are not added up front and then sent in one burst
		$this->assertLessThan($tasks['b']->connection_timestamp, $received['a']);
		$this->assertLessThan($tasks['c']->connection_timestamp, $received['b']);
	}

	public function testAbortGracefulFinalisesRetryableFailuresInFlight(): void
	{
		$errors = [];

		$events = (new CurlEvents())
			->setOnComplete(function (CurlEventArguments $arguments)
			{
				if ($arguments->task->id === 'first')
				{
					$arguments->curl->abortGraceful();
				}
			})
			->setOnError(function (CurlEventArguments $arguments) use (&$errors)
			{
				$errors[] = $arguments->task->id;
			});

		# only curl errors are retryable here: "first" completes on its first attempt and aborts the run,
		# "second" (a missing file) fails with a retryable curl error and must not be dropped
		$curl = new Curl([CurlOptions::OPTION_THREADS => 2, CurlOptions::OPTION_MAX_ATTEMPTS => 100, CurlOptions::OPTION_RETRY_HTTP_CODES => []]);

		$curl->add($this->file('first.txt'), 'first');
		$curl->add('file://' . $this->dir . '/missing.txt', 'second');

		$ids = [];

		foreach ($curl->query($events)->get() as $response)
		{
			$ids[] = $response->id;
		}

		sort($ids);

		$this->assertSame(['first', 'second'], $ids);
		$this->assertContains('second', $errors);
		$this->assertTrue($curl->isAbortedGraceful());
		$this->assertSame(0, $curl->tasks->countIncomplete());
	}

	public function testRetriesUntilMaxAttempts(): void
	{
		$curl = new Curl([CurlOptions::OPTION_MAX_ATTEMPTS => 3]);

		$curl->add('file://' . $this->dir . '/missing.txt');

		$response = $curl->query()->first();

		$this->assertSame(CURLE_FILE_COULDNT_READ_FILE, $response->error_code);
		$this->assertSame(3, $response->attempts);
	}

	public function testRetryCurlErrorsNarrowsRetries(): void
	{
		$curl = new Curl([CurlOptions::OPTION_MAX_ATTEMPTS => 3, CurlOptions::OPTION_RETRY_CURL_ERRORS => [CURLE_COULDNT_CONNECT]]);

		$curl->add('file://' . $this->dir . '/missing.txt');

		$this->assertSame(1, $curl->query()->first()->attempts);
	}
}
