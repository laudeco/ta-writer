<?php

declare(strict_types=1);

namespace App\Browser;

use HeadlessChromium\Browser;
use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Page;
use Symfony\Component\Process\Process;

/**
 * Chrome started and driven from PHP (chrome-php/chrome, DevTools protocol), with a profile kept on disk.
 *
 * The login window (headed) needs a display: when the display is not running, it is started first (docker/php/novnc.sh),
 * and Chrome is given its DISPLAY explicitly.
 */
final class ChromeSession implements BrowserSessionInterface
{
    private ?Browser $browser = null;
    private ?Page $page = null;
    private ?string $openedUrl = null;

    public function __construct(
        private readonly string $profileDir,
        private readonly string $chromeBinary,
        private readonly string $display = ':99',
    ) {
    }

    public function start(bool $headless): void
    {
        $this->close();
        $this->releaseProfile();
        if (!is_dir($this->profileDir) && !mkdir($this->profileDir, 0700, true) && !is_dir($this->profileDir)) {
            throw new \RuntimeException(sprintf('Cannot create the browser profile %s', $this->profileDir));
        }

        $options = [
            'headless' => $headless,
            'noSandbox' => true,
            'userDataDir' => $this->profileDir,
            'windowSize' => [1440, 900],
            'startupTimeout' => 60,
            'customFlags' => ['--disable-gpu', '--disable-dev-shm-usage'],
        ];
        if ($headless) {
            $this->browser = (new BrowserFactory($this->chromeBinary))->createBrowser($options);
            $this->page = null;

            return;
        }

        $this->ensureDisplay();
        // the environment is given whole to Chrome: DISPLAY added to the one the process already has
        $options['envVariables'] = ['DISPLAY' => $this->display] + getenv();
        try {
            $this->browser = (new BrowserFactory($this->chromeBinary))->createBrowser($options);
        } catch (\Throwable $e) {
            throw new NotAuthenticatedException(sprintf(
                "La fenêtre de connexion AGIR n'a pas pu s'ouvrir sur l'écran %s (%s). Lancez « make login-browser », ouvrez http://127.0.0.1:6080/vnc.html, puis relancez. Rien n'a été écrit.",
                $this->display,
                $e->getMessage(),
            ), 0, $e);
        }
        $this->page = null;
    }

    /**
     * Starts the virtual display and its noVNC viewer when they are not running yet, and waits for the display socket.
     */
    private function ensureDisplay(): void
    {
        $socket = '/tmp/.X11-unix/X'.ltrim($this->display, ':');
        if (file_exists($socket)) {
            return;
        }

        // the script runs detached (its servers outlive this request); the variable is set on its command line
        Process::fromShellCommandline(sprintf('AGIR_DISPLAY=%s novnc.sh >/dev/null 2>&1 &', escapeshellarg($this->display)))->run();

        $deadline = microtime(true) + 10;
        while (!file_exists($socket)) {
            if (microtime(true) > $deadline) {
                throw new NotAuthenticatedException(sprintf(
                    "L'écran virtuel %s ne démarre pas (novnc.sh introuvable ou Xvfb en échec). Lancez « make login-browser » dans le conteneur php, puis relancez.",
                    $this->display,
                ));
            }
            usleep(200000);
        }
    }

    public function open(string $url): void
    {
        if ($this->browser === null) {
            throw new \LogicException('The browser is not started.');
        }
        // one page for the whole run: a request on the same address reuses it, without a new tab and a new navigation
        if ($this->page === null) {
            $this->page = $this->browser->createPage();
        }
        if ($this->openedUrl === $url) {
            return;
        }
        $this->page->navigate($url)->waitForNavigation(Page::DOM_CONTENT_LOADED, 60000);
        $this->openedUrl = $url;
    }

    public function evaluate(string $expression): mixed
    {
        if ($this->page === null) {
            throw new \LogicException('No page is open: call open() first.');
        }

        return $this->page->evaluate($expression)->getReturnValue(120000);
    }

    public function close(): void
    {
        $this->browser?->close();
        $this->browser = null;
        $this->page = null;
        $this->openedUrl = null;
    }

    /**
     * Chrome keeps its profile locked (SingletonLock, a link to "host-pid"). A lock held by a live browser stops the run
     * with a message: that window may be the one of a login in progress, so it is not closed from here. A lock left by a
     * browser that is gone is removed.
     */
    private function releaseProfile(): void
    {
        $lock = $this->profileDir.'/SingletonLock';
        if (!is_link($lock)) {
            return;
        }
        $target = (string) readlink($lock);
        $pid = (int) substr($target, (int) strrpos($target, '-') + 1);
        if ($pid > 0 && $this->isRunning($pid)) {
            throw new NotAuthenticatedException(sprintf(
                "Une fenêtre Chrome est déjà ouverte sur le profil AGIR (processus %d). Fermez-la (dans noVNC : http://127.0.0.1:6080/vnc.html), puis relancez. Rien n'a été écrit.",
                $pid,
            ));
        }
        unlink($lock);
    }

    private function isRunning(int $pid): bool
    {
        $stat = @file_get_contents('/proc/'.$pid.'/stat');
        if ($stat === false) {
            return false;
        }
        // "pid (name) S ...": the state letter follows the closing parenthesis; a zombie has exited
        return preg_match('/\) ([A-Za-z])/', $stat, $state) === 1 && $state[1] !== 'Z';
    }
}
