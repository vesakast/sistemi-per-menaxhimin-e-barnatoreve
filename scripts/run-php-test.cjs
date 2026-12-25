const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const testName = process.argv[2];
const allowed = new Set(['test-business-rules.php', 'test-stock-integration.php', 'test-professor-review.php', 'test-api-auth.php']);
if (!allowed.has(testName)) {
  console.error('Unknown PHP test.');
  process.exit(2);
}

let php = process.env.PHP_BIN || 'php';
const laragonPhp = 'C:\\laragon\\bin\\php';
if (!process.env.PHP_BIN && fs.existsSync(laragonPhp)) {
  const candidates = fs.readdirSync(laragonPhp)
    .filter((name) => name.startsWith('php-'))
    .map((name) => path.join(laragonPhp, name, 'php.exe'))
    .filter((candidate) => fs.existsSync(candidate))
    .sort();
  if (candidates.length) php = candidates[candidates.length - 1];
}
const result = spawnSync(php, [path.join(__dirname, testName)], { stdio: 'inherit' });
if (result.error) {
  console.error(`Could not run PHP test: ${result.error.message}`);
  process.exit(2);
}
process.exit(result.status ?? 1);
