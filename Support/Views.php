<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support;

use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Plugin;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\View as ViewFactory;
use Illuminate\View\FileViewFinder;

/**
 * Renders the plugin's SSH scripts. Registers the view namespace on demand, so cached API routes
 * keep working when the plugin did not boot (see README, "Route cache").
 */
final class Views
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function make(string $name, array $data = []): View
    {
        $finder = ViewFactory::getFinder();
        $paths = $finder instanceof FileViewFinder ? ($finder->getHints()[Plugin::VIEWS] ?? []) : [];
        if (! in_array(Plugin::viewsPath(), (array) $paths, true)) {
            ViewFactory::prependNamespace(Plugin::VIEWS, Plugin::viewsPath());
        }

        return view(Plugin::VIEWS.'::'.$name, $data);
    }
}
