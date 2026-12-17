<?php

namespace Stackstra\Tools\CsFixer;

use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;

abstract class LineFixer implements FixerInterface
{
	abstract protected function fixLines(array $lines, array $protected): array;

	abstract protected function summary(): string;

	/** @var string[] the current lines with string and comment contents blanked out, byte for byte */
	protected array $masked = [];

	public function fix(SplFileInfo $file, Tokens $tokens): void
	{
		$code = $tokens->generateCode();

		$this->masked = explode("\n", static::mask($code));

		$lines = explode("\n", $code);
		$fixed = $this->fixLines($lines, static::protectedLines($code));

		if ($fixed !== $lines)
		{
			$tokens->setCode(implode("\n", $fixed));
		}
	}

	protected static function protectedLines(string $code): array
	{
		$protected = [];
		$line      = 1;
		$heredoc   = false;

		foreach (token_get_all($code) as $token)
		{
			$text = is_array($token) ? $token[1] : $token;

			if (is_array($token))
			{
				     if ($token[0] === T_START_HEREDOC) { $heredoc = true;  }
				else if ($token[0] === T_END_HEREDOC)   { $heredoc = false; }
			}

			$breaks = substr_count($text, "\n");

			$is_string = is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true);

			if ($breaks and ($heredoc or $is_string))
			{
				for ($i = 1; $i <= $breaks; $i++)
				{
					$protected[$line + $i] = true;
				}
			}

			$line += $breaks;
		}

		return $protected;
	}

	protected static function mask(string $code): string
	{
		$masked = '';

		foreach (token_get_all($code) as $token)
		{
			$text = is_array($token) ? $token[1] : $token;

			$is_masked = is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);

			if ($is_masked)
			{
				# keep newlines so line numbers and byte offsets stay identical
				$text = preg_replace('/[^\n]/', '_', $text);

				if ($text === null)
				{
					throw new \RuntimeException(preg_last_error_msg());
				}
			}

			$masked .= $text;
		}

		return $masked;
	}

	protected static function indent(string $line): string
	{
		preg_match('/^[\t ]*/', $line, $match);

		return $match[0];
	}

	public function getDefinition(): FixerDefinitionInterface
	{
		return new FixerDefinition($this->summary(), [new CodeSample("<?php\n")]);
	}

	public function isCandidate(Tokens $tokens): bool { return true;  }
	public function isRisky(): bool                   { return false; }
	public function getPriority(): int                { return -100;  }

	public function supports(SplFileInfo $file): bool
	{
		return true;
	}
}
