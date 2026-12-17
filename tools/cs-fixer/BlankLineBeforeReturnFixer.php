<?php

namespace Stackstra\Tools\CsFixer;

class BlankLineBeforeReturnFixer extends LineFixer
{
	public function getName(): string
	{
		return 'Stackstra/blank_line_before_return';
	}

	protected function summary(): string
	{
		return 'Puts a blank line before a "return" statement on its own line, unless it opens the block or follows a comment.';
	}

	protected function fixLines(array $lines, array $protected): array
	{
		$result = [];

		foreach ($lines as $index => $line)
		{
			$previous = $index > 0 ? $lines[$index - 1] : '';

			if (!isset($protected[$index + 1]) and static::needsBlankLine($previous, $line))
			{
				$result[] = '';
			}

			$result[] = $line;
		}

		return $result;
	}

	private static function needsBlankLine(string $previous, string $line): bool
	{
		if (!str_starts_with(trim($line), 'return') or str_contains($line, '}'))
		{
			return false;
		}

		$previous_trimmed = trim($previous);

		if ($previous_trimmed === '' or str_ends_with($previous_trimmed, '{') or preg_match('/^(#|\/\/)/', $previous_trimmed))
		{
			return false;
		}

		return static::indent($previous) === static::indent($line);
	}
}
