<?php

namespace Stackstra\Tests\Tools;

use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;
use Stackstra\Tests\TestCase;
use Stackstra\Tools\CsFixer\OrphanedAlignmentFixer;

require_once __DIR__ . '/../../tools/cs-fixer/LineFixer.php';
require_once __DIR__ . '/../../tools/cs-fixer/OrphanedAlignmentFixer.php';

class OrphanedAlignmentFixerTest extends TestCase
{
	private function fix(string $code): string
	{
		$tokens = Tokens::fromCode($code);

		(new OrphanedAlignmentFixer())->fix(new SplFileInfo(__FILE__), $tokens);

		return $tokens->generateCode();
	}

	public function testCollapsesOrphanedPadding(): void
	{
		$this->assertSame("<?php\n\n\$a = 1;\n", $this->fix("<?php\n\n\$a  = 1;\n"));
	}

	public function testKeepsRealAlignment(): void
	{
		$code = "<?php\n\$a   = 1;\n\$bcd = 2;\n";

		$this->assertSame($code, $this->fix($code));
	}

	public function testLeavesStringsAndCommentsAlone(): void
	{
		$code = "<?php\n\nfunction f()\n{\n\t# note:  = here\n\treturn \"a  = b\";\n}\n";

		$this->assertSame($code, $this->fix($code));
	}
}
