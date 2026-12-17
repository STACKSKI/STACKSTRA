<?php

namespace Stackstra\Tools\CsFixer;

class BlankLineAfterAssignmentFixer extends LineFixer
{
	public function getName(): string
	{
		return 'Stackstra/blank_line_after_assignment';
	}

	protected function summary(): string
	{
		return 'Separates single-line assignments from neighbouring statements of another kind, unless the next statement starts with the assigned variable.';
	}

	protected function fixLines(array $lines, array $protected): array
	{
		$result = [];

		foreach ($lines as $index => $line)
		{
			$result[] = $line;

			if (!isset($lines[$index + 1]) or isset($protected[$index + 1]) or isset($protected[$index + 2]))
			{
				continue;
			}

			$next = $lines[$index + 1];

			if (static::indent($line) !== static::indent($next) or !static::isStatement($line) or !static::isStatement($next))
			{
				continue;
			}

			$variable      = static::assignedVariable($line);
			$next_variable = static::assignedVariable($next);

			$is_assignment_then_other = $variable !== null && $next_variable === null && !str_starts_with(trim($next), $variable);
			$is_other_then_assignment = $variable === null && $next_variable !== null;

			if ($is_assignment_then_other or $is_other_then_assignment)
			{
				$result[] = '';
			}
		}

		return $result;
	}

	private static function isStatement(string $line): bool
	{
		$trimmed = trim($line);

		if ($trimmed === '' or str_contains($line, '{') or str_contains($line, '}'))
		{
			return false;
		}

		# lines that continue a previous statement or aren't plain statements:
		# closing brackets, method/concat/ternary continuations, comments, boolean
		# continuations, and control-flow keywords (return, break, continue)
		if (preg_match('/^(\)|\]|->|\.|\?|:|\/\/|#|\*|\/\*|&&|\|\||and |or |return\b|break;|continue;)/', $trimmed) === 1)
		{
			return false;
		}

		return str_ends_with(rtrim($line), ';');
	}

	private static function assignedVariable(string $line): ?string
	{
		# a line starting with an assignment target: $var, optionally followed by
		# ->property or [key] parts (alignment spaces allowed before "["), then an
		# assignment operator (=, .=, +=, -=, *=, /=, ??=) that isn't == or =>;
		# captures the base variable name, e.g. "$response" from "$response->content = ..."
		if (preg_match('/^\s*(\$\w+)(?:->\w+|\s*\[[^\]]*\])*\s*(?:[.+\-*\/]?=|\?\?=)(?![=>])/', $line, $match) === 1)
		{
			return $match[1];
		}

		return null;
	}
}
