<?php

namespace Stackstra\Tests\Curl;

use Closure;
use Stackstra\Curl\CurlTask;

/**
 * A minimal HTTP server living inside the test process: no child process, no external service.
 * It is driven from curl's progress callback (see task()), which libcurl calls repeatedly while
 * transfers are in flight, so the server and Curl::query() take turns on a loopback socket.
 */
class LocalHttpServer
{
	private $socket;

	private int $port;

	/** @var resource[] */
	private array $connections = [];

	/** @var string[] */
	private array $buffers = [];

	/** @var array[] every request served, in order */
	public array $requests = [];

	/**
	 * @param Closure(array $request): string $handler returns the raw HTTP response for a parsed request
	 */
	public function __construct(private Closure $handler)
	{
		$this->socket = stream_socket_server('tcp://127.0.0.1:0', $error_code, $error);

		if ($this->socket === false)
		{
			throw new \RuntimeException("unable to open a local test socket: $error");
		}

		stream_set_blocking($this->socket, false);

		$name = stream_socket_get_name($this->socket, false);

		$this->port = (int) substr(strrchr($name, ':'), 1);
	}

	public function __destruct()
	{
		foreach ($this->connections as $connection)
		{
			fclose($connection);
		}

		fclose($this->socket);
	}

	public function url(string $path = '/', array $query = []): string
	{
		return "http://127.0.0.1:$this->port$path" . ($query ? '?' . http_build_query($query) : '');
	}

	public function task(string $path = '/', array $query = [], $id = null): CurlTask
	{
		$task = new CurlTask($this->url($path, $query), $id);

		$task->onProgress(fn() => $this->serve());

		return $task;
	}

	public static function response(int $code, string $body = '', array $headers = []): string
	{
		$headers += ['Content-Length' => strlen($body), 'Connection' => 'close'];

		$lines = "HTTP/1.1 $code Test\r\n";

		foreach ($headers as $name => $value)
		{
			$lines .= "$name: $value\r\n";
		}

		return "$lines\r\n$body";
	}

	public function serve(): int
	{
		while ($connection = @stream_socket_accept($this->socket, 0))
		{
			stream_set_blocking($connection, false);

			$this->connections[(int) $connection] = $connection;
			$this->buffers[(int) $connection]     = '';
		}

		foreach ($this->connections as $id => $connection)
		{
			$this->buffers[$id] .= (string) fread($connection, 65536);

			$request = static::parse($this->buffers[$id]);

			if ($request === null)
			{
				continue;
			}

			$this->requests[] = $request;

			fwrite($connection, ($this->handler)($request));
			fclose($connection);

			unset($this->connections[$id], $this->buffers[$id]);
		}

		return 0;
	}

	/**
	 * @return array|null the parsed request, or null while it is still incomplete
	 */
	private static function parse(string $buffer): ?array
	{
		$end = strpos($buffer, "\r\n\r\n");

		if ($end === false)
		{
			return null;
		}

		$lines = explode("\r\n", substr($buffer, 0, $end));

		[$method, $target] = explode(' ', array_shift($lines));

		$headers = [];

		foreach ($lines as $line)
		{
			[$name, $value] = explode(':', $line, 2);

			$headers[strtolower($name)] = trim($value);
		}

		$body = substr($buffer, $end + 4);

		if (strlen($body) < (int) ($headers['content-length'] ?? 0))
		{
			return null;
		}

		parse_str((string) parse_url($target, PHP_URL_QUERY), $query);

		return ['method' => $method, 'path' => parse_url($target, PHP_URL_PATH), 'query' => $query, 'headers' => $headers, 'body' => $body];
	}
}
