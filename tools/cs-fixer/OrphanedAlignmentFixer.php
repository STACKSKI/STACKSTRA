<?php

namespace Stackstra\Tools\CsFixer;

class OrphanedAlignmentFixer extends LineFixer
{
	public function getName(): string
	{
		return 'Stackstra/orphaned_alignment';
	}

	protected function summary(): string
	{
		return 'Collapses alignment padding before "=" or "=>" on a line that has no neighbouring line of the same kind to align with.';
	}

	public function getPriority(): int
	{
		return -110;
	}

	protected function fixLines(array $lines, array $protected): array
	{
		foreach ($lines as $index => $line)
		{
			if (isset($protected[$index + 1]))
			{
				continue;
			}

			# detection runs on the masked line, so padding inside strings and comments is never touched
			$masked = $this->masked[$index] ?? $line;

			$padding = static::padding($masked);

			if ($padding === null)
			{
				continue;
			}

			[$operator, $offset, $length] = $padding;

			$column = static::operatorColumn($masked, $operator);

			if (static::operatorColumn($this->masked[$index - 1] ?? '', $operator) === $column or static::operatorColumn($this->masked[$index + 1] ?? '', $operator) === $column)
			{
				continue;
			}

			# the masked line has the same byte offsets, so the spaces can be collapsed in place
			$lines[$index] = substr_replace($line, ' ', $offset, $length);
		}

		return $lines;
	}

	/**
	 * @return array{string, int, int}|null [operator, byte offset of the padding, padding length]
	 */
	private static function padding(string $line): ?array
	{
		# 2+ spaces after a non-space, directly before "=>" or a plain "=" followed by whitespace
		if (preg_match('/\S( {2,})(=>|=)\s/', $line, $match, PREG_OFFSET_CAPTURE) === 1)
		{
			return [$match[2][0], $match[1][1], strlen($match[1][0])];
		}

		return null;
	}

	private static function operatorColumn(string $line, string $operator): ?int
	{
		$pattern = $operator === '=>'
			? '/\s=>\s/'                     # the first " => "
			: '/[^=!<>.+\-*\/?\s]\s*(=)(?![=>])/';  # the first plain "=" (not ==, ===, !=, <=, >=, .=, =>)

		if (preg_match($pattern, $line, $match, PREG_OFFSET_CAPTURE) !== 1)
		{
			return null;
		}

		# byte offset on the masked line; tabs only appear as leading indentation, so one byte is one column
		return $operator === '=>' ? $match[0][1] + 1 : $match[1][1];
	}
}
