<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WarnsAboutSkippedFiles;
use App\Domain\Generator\SiteGenerator;
use App\Domain\Onboarding\SiteInstallation;
use Composer\Autoload\ClassLoader;
use Illuminate\Console\Command;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Process\InvokedProcessPool;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use ReflectionClass;
use Uri\Rfc3986\Uri;

class ServeCommand extends Command
{
    use WarnsAboutSkippedFiles;

    private const int DEFAULT_EDITOR_PORT = 8000;

    private const int DEFAULT_PREVIEW_PORT = 8001;

    protected $signature = 'pluma:serve {--host=127.0.0.1 : The host both servers bind to}';

    protected $description = 'Generate the site, start the development server and regenerate the site when its files change';

    public function handle(): int
    {
        $host = (string) $this->option('host');

        if (! $this->isValidHost($host)) {
            $this->error("The host [$host] is not a valid host name or IP address.");

            return self::FAILURE;
        }

        $installation = $this->laravel->make(SiteInstallation::class);

        if ($installation->exists()) {
            $this->generateSite();
        } else {
            $this->prepareOnboarding($installation);
        }

        $servers = $this->startServers($host);
        $watcher = $this->startWatcher();

        $this->waitWhileReadingOutput($servers, $watcher);

        $watcher->stop();

        return self::SUCCESS;
    }

    private function generateSite(): void
    {
        $this->info('Generating static site...');
        $this->laravel->make(SiteGenerator::class)->generateAll();
        $this->warnAboutSkippedFiles();
        $this->info('Site generated.');
    }

    private function prepareOnboarding(SiteInstallation $installation): void
    {
        // The preview server does not start without the directory it serves.
        Storage::disk('current')->makeDirectory('site');

        $this->info("There is no Pluma site in {$installation->path()}");
        $this->info('Open '.config('pluma.editor_url').' to create it.');
    }

    private function startServers(string $host): InvokedProcessPool
    {
        $editorUrl = Uri::parse((string) config('pluma.editor_url'));
        $previewUrl = Uri::parse((string) config('pluma.url'));
        $editorPort = $editorUrl?->getPort() ?? self::DEFAULT_EDITOR_PORT;
        $previewPort = $previewUrl?->getPort() ?? self::DEFAULT_PREVIEW_PORT;
        $allowedHosts = $this->allowedHosts($host, $editorUrl?->getHost(), $previewUrl?->getHost());

        return Process::pool(function (Pool $pool) use ($host, $editorPort, $previewPort, $allowedHosts) {
            $pool->path(base_path())
                ->forever()
                ->env([...$this->siteEnvironment(), 'PLUMA_ALLOWED_HOSTS' => $allowedHosts])
                ->tty(Process::supportsTty())
                ->command([PHP_BINARY, 'artisan', 'serve', "--host=$host", "--port=$editorPort", '--no-reload']);
            $pool->forever()
                ->env(['PLUMA_ALLOWED_HOSTS' => $allowedHosts])
                ->tty(Process::supportsTty())
                ->command([
                    PHP_BINARY, '-S', $this->hostWithPort($host, $previewPort),
                    '-t', Storage::disk('current')->path('site'), base_path('resources/preview-server.php'),
                ]);
        })->start($this->printOutput(...));
    }

    private function startWatcher(): InvokedProcess
    {
        return Process::path(base_path())
            ->forever()
            ->env($this->siteEnvironment())
            ->tty(Process::supportsTty())
            ->start([PHP_BINARY, 'artisan', 'pluma:watch', '--no-interaction'], $this->printOutput(...));
    }

    /**
     * The variables that make a child process work on the site being served.
     *
     * @return array{CURRENT_PATH: string, AUTOLOAD_PATH: string}
     */
    private function siteEnvironment(): array
    {
        $vendorDirectory = dirname((new ReflectionClass(ClassLoader::class))->getFileName(), 2);

        return [
            'CURRENT_PATH' => Storage::disk('current')->path('/'),
            'AUTOLOAD_PATH' => "$vendorDirectory/autoload.php",
        ];
    }

    private function printOutput(string $type, string $output): void
    {
        echo $output;
    }

    private function waitWhileReadingOutput(InvokedProcessPool $servers, InvokedProcess $watcher): void
    {
        while ($servers->running()->isNotEmpty()) {
            $watcher->running();

            usleep(100_000);
        }
    }

    private function isValidHost(string $host): bool
    {
        $unbracketedHost = preg_match('/^\[(.+)\]$/', $host, $matches) === 1 ? $matches[1] : $host;

        if ($unbracketedHost !== $host) {
            return filter_var($unbracketedHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    private function hostWithPort(string $host, int $port): string
    {
        if (str_contains($host, ':') && ! str_starts_with($host, '[')) {
            return "[$host]:$port";
        }

        return "$host:$port";
    }

    private function allowedHosts(string $boundHost, ?string ...$urlHosts): string
    {
        $hosts = [
            ...explode(',', (string) config('pluma.allowed_hosts')),
            in_array($boundHost, ['0.0.0.0', '::', '[::]'], true) ? '' : $boundHost,
            ...$urlHosts,
        ];

        return implode(',', array_unique(array_filter(array_map(fn (?string $host): string => trim((string) $host), $hosts))));
    }
}
