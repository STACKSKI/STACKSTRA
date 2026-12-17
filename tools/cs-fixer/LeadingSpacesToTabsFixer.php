<?php

namespace Stackstra\Tools\CsFixer;

class LeadingSpacesToTabsFixer extends LineFixer
{
	public function getName(): string
	{
		return 'Stackstra/leading_spaces_to_tabs';
	}

	protected function summary(): string
	{
		return 'Converts leading groups of 4 spaces to tabs, leaving alignment spaces after tabs untouched.';
	}

	public function getPriority(): int
	{
		return -90;
	}

	protected function fixLines(array $lines, array $protected): array
	{
		foreach ($lines as $index => $line)
		{
			if (isset($protected[$index + 1]))
			{
				continue;
			}

			if (preg_match('/^((?:    )+)(.*)$/s', $line, $match))
			{
				$lines[$index] = str_repeat("\t", strlen($match[1]) / 4) . $match[2];
			}
		}

		return $lines;
	}
}
