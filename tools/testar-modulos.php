<?php

// Broad regression on a private disposable clone. Never refresh the working database.
$root = dirname(__DIR__);
chdir($root);
require $root.'/vendor/autoload.php';
$mode = $argv[1] ?? '';
$pristine = ['tests/Feature/PublicPautaTest.php', 'tests/Feature/MarketplaceExperienceTest.php', 'tests/Feature/Billing/BillingMaturityAuditTest.php', 'tests/Feature/NavigationIntegrationTest.php'];
if ($mode === 'executar' && isset($argv[2]) && in_array($argv[2], $pristine, true)) { $mode = 'vazio'; }
if (! in_array($mode, ['preparar', 'executar', 'verificar', 'vazios', 'vazio', 'resumir'], true)) {
    fwrite(STDERR, "Uso: php tools/testar-modulos.php preparar|executar|verificar|vazios|resumir\n");
    exit(1);
}
if ($mode === 'resumir') {
    $selection = json_decode(file_get_contents($root.'/storage/logs/testes-modulos-seleccao.json'), true, flags: JSON_THROW_ON_ERROR);
    $keys = ['tests', 'assertions', 'failures', 'errors', 'skipped'];
    $totals = array_fill_keys([...$keys, 'passed'], 0);
    $rows = []; $missing = [];
    foreach (array_unique(array_merge($selection['included'], $selection['excluded'])) as $file) {
        $path = $file === 'tests/Unit/Produtos/ProdutoFrontendTest.php'
            ? $root.'/storage/logs/testes-produtos-memoria-junit.xml'
            : $root.'/storage/logs/modulos-'.substr(sha1($file), 0, 12).'.xml';
        if (! is_file($path) || filesize($path) === 0) { $missing[] = $file; continue; }
        $document = new DOMDocument;
        if (! $document->load($path, LIBXML_NONET)) { $missing[] = $file; continue; }
        $suite = $document->getElementsByTagName('testsuite')->item(0);
        if (! $suite) { $missing[] = $file; continue; }
        $row = ['file' => $file];
        foreach ($keys as $key) { $row[$key] = (int) $suite->getAttribute($key); }
        $row['passed'] = $row['tests'] - $row['failures'] - $row['errors'] - $row['skipped'];
        foreach (array_keys($totals) as $key) { $totals[$key] += $row[$key]; }
        $rows[] = $row;
    }
    file_put_contents($root.'/storage/logs/testes-modulos-resumo.json', json_encode(['generated_at' => date(DATE_ATOM), 'totals' => $totals, 'files' => $rows, 'missing' => $missing], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo json_encode($totals, JSON_THROW_ON_ERROR).PHP_EOL;
    echo 'Ficheiros: '.count($rows).'; resultados em falta: '.count($missing).PHP_EOL;
    exit($missing || $totals['errors'] || $totals['failures'] ? 1 : 0);
}
if (file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Configuração em cache: recusar execução sem confirmar o isolamento.');
}
$env = Dotenv\Dotenv::parse(file_get_contents($root.'/.env'));
if (($env['DB_CONNECTION'] ?? '') !== 'mysql'
    || ($env['DB_DATABASE'] ?? '') !== 'logigate_testing'
    || ! in_array($env['DB_HOST'] ?? '', ['127.0.0.1', 'localhost'], true)
    || ! empty($env['DB_URL'])) {
    throw new RuntimeException('A origem tem de ser a instalação MySQL local confirmada.');
}
$manifestPath = $root.'/storage/logs/testes-modulos-manifest.json';
$pdo = new PDO('mysql:host='.$env['DB_HOST'].';port='.($env['DB_PORT'] ?? 3306).';dbname=logigate_testing;charset=utf8mb4', $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'logigate_testing') {
    throw new RuntimeException('Origem inesperada.');
}
if ($mode === 'preparar') {
    $database = 'logigate_testing_v1_'.bin2hex(random_bytes(5));
    $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    $unsafe = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB'")->fetchAll(PDO::FETCH_COLUMN);
    if ($unsafe) { throw new RuntimeException('Todas as tabelas devem suportar transacções.'); }
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `'.$database.'`');
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $database) { throw new RuntimeException('Destino inesperado.'); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $counts = []; $checksums = [];
    $protected = [];
    foreach (glob($root.'/.env*') as $path) { if (is_file($path)) { $protected[basename($path)] = hash_file('sha256', $path); } }
    foreach ($tables as $table) {
        if (! preg_match('/^[a-zA-Z0-9_]+$/', $table)) { throw new RuntimeException('Identificador inválido.'); }
        $ddl = $pdo->query('SHOW CREATE TABLE `logigate_testing`.`'.$table.'`')->fetch(PDO::FETCH_NUM)[1];
        $pdo->exec($ddl);
        $pdo->exec('INSERT INTO `'.$table.'` SELECT * FROM `logigate_testing`.`'.$table.'`');
        $counts[$table] = (int) $pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn();
        $checksums[$table] = $pdo->query('CHECKSUM TABLE `logigate_testing`.`'.$table.'` EXTENDED')->fetch(PDO::FETCH_ASSOC)['Checksum'];
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    file_put_contents($manifestPath, json_encode(['database' => $database, 'source' => 'logigate_testing', 'created_at' => date(DATE_ATOM), 'source_counts' => $counts, 'source_checksums' => $checksums, 'protected_hashes' => $protected], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo 'Clone isolado criado: '.$database.'; tabelas: '.count($tables)."\n";
    exit(0);
}
if ($mode === 'vazios') {
    $selection = json_decode(file_get_contents($root.'/storage/logs/testes-modulos-seleccao.json'), true, flags: JSON_THROW_ON_ERROR);
    $results = [];
    foreach ($selection['excluded'] as $file) {
        if ($file === 'tests/Unit/Produtos/ProdutoFrontendTest.php') { continue; }
        $tag = substr(sha1($file), 0, 12);
        $process = proc_open([PHP_BINARY, '-d', 'memory_limit=512M', '-d', 'error_reporting=22527', __FILE__, 'vazio', $file],
            [0 => ['pipe', 'r'], 1 => ['file', $root.'/storage/logs/vazios-'.$tag.'.txt', 'w'], 2 => ['file', $root.'/storage/logs/vazios-'.$tag.'-stderr.txt', 'w']], $pipes, $root);
        if (! is_resource($process)) { throw new RuntimeException('Não foi possível iniciar o teste em base vazia.'); }
        fclose($pipes[0]);
        $code = proc_close($process);
        $results[] = ['file' => $file, 'exit_code' => $code, 'tag' => $tag];
        echo ($code === 0 ? 'OK ' : 'REVER ').$file."\n";
        file_put_contents($root.'/storage/logs/testes-modulos-vazios.json', json_encode($results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }
    exit(count(array_filter($results, fn ($row) => $row['exit_code'] !== 0)) > 0 ? 1 : 0);
}
if ($mode === 'vazio') {
    $selection = json_decode(file_get_contents($root.'/storage/logs/testes-modulos-seleccao.json'), true, flags: JSON_THROW_ON_ERROR);
    if (! in_array($argv[2] ?? '', array_merge($selection['included'], $selection['excluded']), true) || $argv[2] === 'tests/Unit/Produtos/ProdutoFrontendTest.php') {
        throw new RuntimeException('Ficheiro não seleccionado para base vazia.');
    }
    $fresh = 'logigate_testing_v1_'.bin2hex(random_bytes(5));
    $pdo->exec('CREATE DATABASE `'.$fresh.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `'.$fresh.'`');
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'logigate_testing' AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        if (! preg_match('/^[a-zA-Z0-9_]+$/', $table)) { throw new RuntimeException('Identificador inválido.'); }
        $ddl = $pdo->query('SHOW CREATE TABLE `logigate_testing`.`'.$table.'`')->fetch(PDO::FETCH_NUM)[1];
        $pdo->exec(preg_replace('/ AUTO_INCREMENT=\d+/', '', $ddl));
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    // The existing schema is under test, not a replay of historical migrations.
    // Every new database has zero application rows; the trait still opens/rolls back transactions.
    \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = true;
    $manifest = ['database' => $fresh, 'source' => 'logigate_testing'];
    echo 'Schema privado sem dados: '.$fresh."\n";
} else {
    $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
}
$database = $manifest['database'] ?? '';
if (! preg_match('/^logigate_testing_v1_[a-f0-9]{10}$/', $database) || ($manifest['source'] ?? '') !== 'logigate_testing') {
    throw new RuntimeException('Manifesto inválido.');
}
if ($mode === 'verificar') {
    $changed = [];
    foreach ($manifest['source_counts'] as $table => $count) {
        if (! preg_match('/^[a-zA-Z0-9_]+$/', $table)) { throw new RuntimeException('Identificador inválido.'); }
        if ((int) $pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn() !== $count) { $changed[] = $table; }
    }
    $changedContent = []; $changedConfig = [];
    foreach ($manifest['source_checksums'] ?? [] as $table => $checksum) {
        if (! preg_match('/^[a-zA-Z0-9_]+$/', $table)) { throw new RuntimeException('Identificador inválido.'); }
        if ($pdo->query('CHECKSUM TABLE `'.$table.'` EXTENDED')->fetch(PDO::FETCH_ASSOC)['Checksum'] !== $checksum) { $changedContent[] = $table; }
    }
    foreach ($manifest['protected_hashes'] ?? [] as $name => $hash) {
        if (basename($name) !== $name || ! is_file($root.'/'.$name) || hash_file('sha256', $root.'/'.$name) !== $hash) { $changedConfig[] = $name; }
    }
    file_put_contents($root.'/storage/logs/testes-modulos-preservacao.json', json_encode(['checked_tables' => count($manifest['source_counts']), 'changed_counts' => $changed, 'changed_content' => $changedContent, 'changed_config' => $changedConfig], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo 'Tabelas verificadas na origem: '.count($manifest['source_counts']).'; contagens diferentes: '.count($changed)."\n";
    echo 'Conteúdos diferentes: '.count($changedContent).'; configurações diferentes: '.count($changedConfig)."\n";
    exit($changed || $changedContent || $changedConfig ? 1 : 0);
}
$pdo->exec('USE `'.$database.'`');
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $database) { throw new RuntimeException('Destino inesperado.'); }
$safe = array_intersect_key($env, array_flip(['DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD', 'APP_KEY']));
$safe = array_merge($safe, ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database,
    'DB_URL' => '', 'V1_TEST_DATABASE' => $database, 'FILESYSTEM_DISK' => 'local', 'AWS_BUCKET' => '',
    'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
    'BCRYPT_ROUNDS' => '4', 'HONGA_ANALISE_ACTIVA' => 'false', 'LOG_CHANNEL' => 'null',
    'HONGA_AUTH_URL' => 'https://central.test', 'HONGA_COBRANCA_URL' => '',
    'HONGAYETU_FACTURACAO_SERVICOS_URL' => '', 'HONGAYETU_FACTURACAO_API_URL' => 'https://sdk.test/logigate/v1']);
foreach ($safe as $key => $value) { putenv($key.'='.$value); $_ENV[$key] = $_SERVER[$key] = $value; }
$files = []; $excluded = [];
foreach (['tests/Feature', 'tests/Unit'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir)) as $file) {
        if (! str_ends_with($file->getFilename(), 'Test.php')) { continue; }
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        $source = file_get_contents($file->getPathname());
        if (preg_match('/\b(RefreshDatabase|DatabaseMigrations|DatabaseTruncation)\b|migrate:fresh/', $source)
            || $relative === 'tests/Unit/Produtos/ProdutoFrontendTest.php') {
            $excluded[] = $relative;
        } else { $files[] = $relative; }
    }
}
sort($files); sort($excluded);
if ($mode === 'vazio') { $files = [$argv[2]]; }
if ($mode !== 'vazio') { file_put_contents($root.'/storage/logs/testes-modulos-seleccao.json', json_encode(['included' => $files, 'excluded' => $excluded], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)); }
if (isset($argv[2])) {
    if (! in_array($argv[2], $files, true)) { throw new RuntimeException('Ficheiro não autorizado pela selecção segura.'); }
    $files = [$argv[2]];
}
echo count($files).' ficheiros seleccionados; '.count($excluded)." separados por recriação de schema ou SQLite em memória.\n";
if (! isset($argv[2])) {
    $results = [];
    foreach ($files as $file) {
        $tag = substr(sha1($file), 0, 12);
        $process = proc_open([PHP_BINARY, '-d', 'memory_limit=512M', '-d', 'error_reporting=22527', __FILE__, 'executar', $file],
            [0 => ['pipe', 'r'], 1 => ['file', $root.'/storage/logs/modulos-'.$tag.'.txt', 'w'], 2 => ['file', $root.'/storage/logs/modulos-'.$tag.'-stderr.txt', 'w']], $pipes, $root);
        if (! is_resource($process)) { throw new RuntimeException('Não foi possível iniciar o processo de teste.'); }
        fclose($pipes[0]);
        $code = proc_close($process);
        $results[] = ['file' => $file, 'exit_code' => $code, 'tag' => $tag];
        echo ($code === 0 ? 'OK ' : 'REVER ').$file."\n";
        file_put_contents($root.'/storage/logs/testes-modulos-execucoes.json', json_encode($results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }
    exit(count(array_filter($results, fn ($row) => $row['exit_code'] !== 0)) > 0 ? 1 : 0);
}
$tag = substr(sha1($files[0]), 0, 12);
$_SERVER['argv'] = array_merge(['phpunit'], $files, ['--no-progress', '--colors=never', '--log-junit', 'storage/logs/modulos-'.$tag.'.xml']);
$_SERVER['argc'] = count($_SERVER['argv']);
require $root.'/vendor/phpunit/phpunit/phpunit';
