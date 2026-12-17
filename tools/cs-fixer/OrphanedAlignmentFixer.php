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

			$operator = static::paddedOperator($line);

			if ($operator === null)
			{
				continue;
			}

			$column = static::operatorColumn($line, $operator);

			if (static::operatorColumn($lines[$index - 1] ?? '', $operator) === $column or static::operatorColumn($lines[$index + 1] ?? '', $operator) === $column)
			{
				continue;
			}

			# collapse the run of spaces before the first "=" / "=>" to a single space
			$lines[$index] = preg_replace('/(\S) {2,}(' . preg_quote($operator, '/') . '\s)/', '$1 $2', $line, 1);
		}

		return $lines;
	}

	private static function paddedOperator(string $line): ?string
	{
		# a statement line with 2+ spaces before "=>" or a plain "=" (not ==, !=, <=, >=, .=, etc.)
		if (preg_match('/\S {2,}(=>|=)\s/', $line, $match) === 1 and !preg_match('/^\s*(#|\/\/|\*)/', $line))
		{
			return $match[1];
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

		$offset = $operator === '=>' ? $match[0][1] + 1 : $match[1][1];

		# tabs only appear as leading indentation, so count them as one column each
		return mb_strlen(substr($line, 0, $offset));
	}
}
