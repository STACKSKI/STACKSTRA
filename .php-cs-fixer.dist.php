<?php

require_once __DIR__ . '/tools/cs-fixer/LineFixer.php';
require_once __DIR__ . '/tools/cs-fixer/LeadingSpacesToTabsFixer.php';
require_once __DIR__ . '/tools/cs-fixer/BlankLineAfterAssignmentFixer.php';
require_once __DIR__ . '/tools/cs-fixer/BlankLineBeforeReturnFixer.php';
require_once __DIR__ . '/tools/cs-fixer/OrphanedAlignmentFixer.php';

use Stackstra\Tools\CsFixer\BlankLineAfterAssignmentFixer;
use Stackstra\Tools\CsFixer\BlankLineBeforeReturnFixer;
use Stackstra\Tools\CsFixer\LeadingSpacesToTabsFixer;
use Stackstra\Tools\CsFixer\OrphanedAlignmentFixer;

$finder = (new PhpCsFixer\Finder())
	->in([__DIR__ . '/src', __DIR__ . '/tests']);

return (new PhpCsFixer\Config())
	->setUsingCache(false)
	->setIndent("\t")
	->setLineEnding("\n")
	->registerCustomFixers([
		new LeadingSpacesToTabsFixer(),
		new BlankLineAfterAssignmentFixer(),
		new BlankLineBeforeReturnFixer(),
		new OrphanedAlignmentFixer(),
	])
	->setRules([
		'no_trailing_whitespace'                 => true,
		'Stackstra/leading_spaces_to_tabs'       => true,
		'Stackstra/blank_line_after_assignment'  => true,
		'Stackstra/blank_line_before_return'     => true,
		'Stackstra/orphaned_alignment'           => true,
	])
	->setFinder($finder);
