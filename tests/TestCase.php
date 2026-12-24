<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended\Tests;

use AlexVanSteenhoven\BoostExtended\BoostExtendedServiceProvider;
use AlexVanSteenhoven\BoostExtended\Syncer;
use AlexVanSteenhoven\BoostExtended\SyncResult;
use Illuminate\Filesystem\Filesystem;
use Laravel\Boost\BoostServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Symfony\Component\Yaml\Yaml;

abstract class TestCase extends Orchestra
{
    protected string $root;

    protected function setUp(): void
    {
        parent::setUp();

        // Boost only starts outside "testing", but Laravel only fakes prompts inside it.
        $this->app['env'] = 'testing';

        $this->root = str_replace('\\', '/', (string) realpath(sys_get_temp_dir())).'/boost-extended-'.bin2hex(random_bytes(6));
        mkdir($this->root);
        $this->app->setBasePath($this->root);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);

        parent::tearDown();
    }

    protected function defineEnvironment($app): void
    {
        $app['env'] = 'local';
    }

    protected function getPackageProviders($app): array
    {
        return [BoostServiceProvider::class, BoostExtendedServiceProvider::class];
    }

    public function putFile(string $path, string $content): void
    {
        (new Filesystem)->ensureDirectoryExists(dirname("{$this->root}/{$path}"));
        file_put_contents("{$this->root}/{$path}", $content);
    }

    public function readFile(string $path): ?string
    {
        return is_file("{$this->root}/{$path}") ? file_get_contents("{$this->root}/{$path}") : null;
    }

    /** @param  array<int, string>  $packages */
    public function sync(array $agents, array $packages = [], bool|array $replace = false, array $config = []): SyncResult
    {
        return (new Syncer($this->root, array_replace_recursive(config('boost-extended.agents'), $config)))->sync($agents, $packages, $replace);
    }

    /** @return array{array<string, mixed>, string} the frontmatter and the prompt */
    public function markdown(string $path): array
    {
        preg_match('/\A---\n(.*?)---\n\n(.*)\z/s', (string) $this->readFile($path), $matches);

        return [Yaml::parse($matches[1]) ?? [], $matches[2]];
    }
}
