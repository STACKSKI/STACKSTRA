<?php

namespace Stackstra\Tests\Console;

use PHPUnit\Framework\Attributes\CoversClass;
use Stackstra\Console\Shell;
use Stackstra\Tests\TestCase;

#[CoversClass(Shell::class)]
class ShellTest extends TestCase
{
	public function testConstruct(): void
	{
		$shell = new Shell('echo hi');

		$this->assertSame('echo hi', $shell->query());

		// command omitted: defaults to an empty string
		$shell = new Shell();

		$this->assertSame('', $shell->query());
	}

	public function testCommand(): void
	{
		$shell = (new Shell())->command('echo test');

		$this->assertSame('echo test', $shell->query());
	}

	public function testOptions(): void
	{
		$shell = (new Shell('cmd'))->options(['-a' => '1', '-b' => null]);

		// numeric-looking argument values are left unescaped by escape()
		$this->assertSame('cmd -a 1 -b', $shell->query());

		// subsequent call adds to (not replaces) the existing options
		$shell->options(['-c' => '2']);
		$this->assertSame('cmd -a 1 -b -c 2', $shell->query());
	}

	public function testOption(): void
	{
		$shell = (new Shell('cmd'))->option('-x', 'value');

		$this->assertSame("cmd -x 'value'", $shell->query());

		// argument omitted: flag with no value
		$shell = (new Shell('cmd'))->option('-y');

		$this->assertSame('cmd -y', $shell->query());
	}

	public function testArgument(): void
	{
		$shell = (new Shell('cmd'))->argument('file.txt')->argument('other file.txt');

		$this->assertSame("cmd 'file.txt' 'other file.txt'", $shell->query());
	}

	public function testQuery(): void
	{
		$shell = (new Shell('cmd'))->option('-a', '1')->argument('arg');

		$this->assertSame("cmd -a 1 'arg'", $shell->query());
	}

	public function testEscape(): void
	{
		// numeric values pass through unescaped
		$this->assertSame('5', Shell::escape(5));
		$this->assertSame('5.5', Shell::escape(5.5));

		// non-numeric values are shell-escaped
		$this->assertSame(escapeshellarg('hello world'), Shell::escape('hello world'));
	}

	public function testCode(): void
	{
		# never executed: null
		$this->assertNull((new Shell('echo hi'))->code());
	}

	public function testReset(): void
	{
		$shell = (new Shell('echo'))->option('-n', 'x');

		$shell->reset();

		$this->assertSame('', $shell->query());
		$this->assertSame('', $shell->output());
		$this->assertNull($shell->code());
	}
}
