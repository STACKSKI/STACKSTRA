<?php

namespace Stackstra\Curl;

use Stackstra\Console\Console;
use Stackstra\Etc\Convert;
use Stackstra\Exceptions\Exceptions;
use Stackstra\Types\Items;

class Curl
{
	const string ABORT_IMMEDIATE = 'immediate';
	const string ABORT_GRACEFUL  = 'graceful';

	const float SELECT_TIMEOUT = 0.01;

	readonly public CurlOptions  $options;
	readonly public CurlTasks    $tasks;
	readonly public CurlThrottle $throttle;

	private ?string $abort = null;

	private $multi_handle = null;

	/** @var CurlTask[] keyed by spl_object_id() of the task handle */
	private array $running = [];

	private ?CurlEvents       $events        = null;
	private ?CurlResponseList $response_list = null;

	public function __construct(array $options = [])
	{
		$this->options  = new CurlOptions($options);
		$this->tasks    = new CurlTasks($this->options);
		$this->throttle = new CurlThrottle($this->options);
	}

	/**
	 * @param $task string|CurlTask|string[]|CurlTask[]
	 * @param $id   null|int|string
	 *
	 * @return $this
	 */
	public function add(string|array|CurlTask $task, $id = null)
	{
		if (is_array($task))
		{
			$is_assoc = Items::isAssoc($task);

			foreach ($task as $id => $item)
			{
				static::add($item, $is_assoc ? $id : null);
			}
		}
		else if (is_object($task))
		{
			if ($id !== null)
			{
				$task->id = $id;
			}

			static::addTask($task);
		}
		else
		{
			static::addURL($task, $id);
		}

		return $this;
	}

	/**
	 * @param $url string
	 * @param $id  null|int|float|string
	 *
	 * @return $this
	 */
	public function addURL(string $url, null|int|float|string $id = null)
	{
		$task = new CurlTask($url, $id);

		$this->tasks->add($task);

		return $this;
	}

	/**
	 * @param $task CurlTask
	 *
	 * @return $this
	 */
	public function addTask(CurlTask $task)
	{
		$this->tasks->add($task);

		return $this;
	}

	public function query(?CurlEvents $events = null): CurlResponseList
	{
		$this->response_list = new CurlResponseList();

		if (!$this->tasks->count())
		{
			Exceptions::warning('task list is empty');

			return $this->response_list;
		}

		if ($this->options->threads() < 1)
		{
			Exceptions::error('the "threads" option must be at least 1');
		}

		$this->events       = $events;
		$this->abort        = null;
		$this->running      = [];
		$this->multi_handle = curl_multi_init();

		do
		{
			$this->startTasks();
			$this->waitForActivity();
			$this->processFinished();
		}
		while ($this->running || ($this->tasks->hasIncomplete() && !$this->isAborted()));

		if ($this->isAborted())
		{
			$this->tasks->abortIncomplete();
		}

		curl_multi_close($this->multi_handle);

		$this->triggerFinalEvents();

		return $this->response_list;
	}

	private function startTasks(): void
	{
		if ($this->isAborted())
		{
			return;
		}

		foreach ($this->tasks->getIncomplete() as $task)
		{
			if (count($this->running) >= $this->options->threads())
			{
				return;
			}

			if ($this->isRunning($task))
			{
				continue;
			}

			if (!$this->throttle->isReady())
			{
				return;
			}

			$this->throttle->log();

			$task->connection_timestamp = microtime(true);
			$task->connection_attempts++;

			curl_multi_add_handle($this->multi_handle, $task->getHandle());

			$this->running[spl_object_id($task->getHandle())] = $task;
		}
	}

	private function waitForActivity(): void
	{
		if (!$this->running and $this->tasks->hasIncomplete() and !$this->isAborted())
		{
			usleep((int) Convert::secondsToMicroseconds($this->throttle->secondsUntilReady()));

			return;
		}

		curl_multi_exec($this->multi_handle, $active);

		if ($active)
		{
			curl_multi_select($this->multi_handle, self::SELECT_TIMEOUT);
			curl_multi_exec($this->multi_handle, $active);
		}
	}

	private function processFinished(): void
	{
		while ($info = curl_multi_info_read($this->multi_handle))
		{
			$task = $this->running[spl_object_id($info['handle'])];

			$this->stopTask($task);

			$response = new CurlResponse($task);
			$response->setError($info['result']);

			$this->handleResponse($task, $response);

			if ($this->isAbortedImmediate())
			{
				$this->stopRunning();

				return;
			}
		}
	}

	private function handleResponse(CurlTask $task, CurlResponse $response): void
	{
		if ($this->shouldRetry($response))
		{
			return;
		}

		$task->close();

		$this->tasks->complete($task->id_internal);

		$this->triggerTaskEvents($task, $response);

		if ($this->isAbortedImmediate())
		{
			$this->tasks->abort($task->id_internal);
		}

		if ($this->options->remember_responses())
		{
			$this->response_list->add($response);
		}

		if ($this->options->progress())
		{
			Console::progress($this->tasks->countComplete(), $this->tasks->count());
		}
	}

	private function shouldRetry(CurlResponse $response): bool
	{
		return !$this->isAborted()
		    && !$response->isOK()
		    && $this->isRetryable($response)
		    && $response->attempts < $this->options->max_attempts();
	}

	private function triggerTaskEvents(CurlTask $task, CurlResponse $response): void
	{
		if (!$this->events)
		{
			return;
		}

		$arguments = new CurlEventArguments(curl: $this, task: $task, response: $response, events: $this->events, response_list: $this->response_list);

		$is_aborting = $this->isAborted();

		$returns   = [];
		$returns[] = $response->isOK() ? $this->events->triggerOnSuccess($arguments) : $this->events->triggerOnError($arguments);
		$returns[] = $this->events->triggerOnComplete($arguments);

		if (in_array(false, $returns, strict: true))
		{
			$this->abort();
		}

		if (!$is_aborting && $this->isAborted())
		{
			$task->aborting = true;

			$this->events->triggerOnAbort($arguments);
		}
	}

	private function triggerFinalEvents(): void
	{
		if (!$this->events)
		{
			return;
		}

		$arguments = new CurlEventArguments(curl: $this, events: $this->events, response_list: $this->response_list);

		if ($this->isAborted())
		{
			$this->events->triggerOnAbortAll($arguments);
		}

		$this->events->triggerOnCompleteAll($arguments);
	}

	private function isRunning(CurlTask $task): bool
	{
		return isset($this->running[spl_object_id($task->getHandle())]);
	}

	private function stopTask(CurlTask $task): void
	{
		curl_multi_remove_handle($this->multi_handle, $task->getHandle());

		unset($this->running[spl_object_id($task->getHandle())]);
	}

	private function stopRunning(): void
	{
		foreach ($this->running as $task)
		{
			$this->stopTask($task);

			$task->close();
		}
	}

	public function abort(): void
	{
		$this->abort = self::ABORT_IMMEDIATE;
	}

	public function abortGraceful(): void
	{
		$this->abort ??= self::ABORT_GRACEFUL;
	}

	public function isAborted():          bool { return $this->abort !== null;                 }
	public function isAbortedImmediate(): bool { return $this->abort === self::ABORT_IMMEDIATE; }
	public function isAbortedGraceful():  bool { return $this->abort === self::ABORT_GRACEFUL;  }

	private function isRetryable(CurlResponse $response): bool
	{
		if ($response->hasError())
		{
			$errors = $this->options->retry_curl_errors();

			return $errors === null || Items::contains($errors, $response->error_code);
		}

		$codes = $this->options->retry_http_codes();

		return $codes === null || Items::contains($codes, $response->http_code);
	}

	/**
	 * @en CURL file_get_contents() equivalent with timeout settings
	 *
	 * $html = curl::file_get_contents('http://site.com', 3);
	 *
	 * @param string $url
	 * @param int $timeout
	 *
	 * @return bool|string
	 */
	public static function fileGetContents($url, $timeout = 30)
	{
		$ch = curl_init();

		curl_setopt($ch, CURLOPT_AUTOREFERER,    true);
		curl_setopt($ch, CURLOPT_HEADER,         0);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
		curl_setopt($ch, CURLOPT_URL,            $url);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);

		$data = curl_exec($ch);

		return $data;
	}
}
