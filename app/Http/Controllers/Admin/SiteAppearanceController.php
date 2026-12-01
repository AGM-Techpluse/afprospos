<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FlashesToast;
use App\Http\Requests\Admin\UpdateAdminThemeRequest;
use App\Http\Requests\Admin\UpdateSiteFaviconRequest;
use App\Http\Requests\Admin\UpdateSiteLogoRequest;
use App\Http\Requests\Admin\UpdateWelcomePaletteRequest;
use Domain\Shared\Application\Commands\UpdateAdminThemeCommand;
use Domain\Shared\Application\Commands\UpdateSiteFaviconCommand;
use Domain\Shared\Application\Commands\UpdateSiteLogoCommand;
use Domain\Shared\Application\Commands\UpdateWelcomePaletteCommand;
use Domain\Shared\Application\DTOs\ActorContext;
use Domain\Shared\Application\Handlers\UpdateAdminThemeHandler;
use Domain\Shared\Application\Handlers\UpdateSiteFaviconHandler;
use Domain\Shared\Application\Handlers\UpdateSiteLogoHandler;
use Domain\Shared\Application\Handlers\UpdateWelcomePaletteHandler;
use Domain\Shared\Application\Queries\AdminThemeQuery;
use Domain\Shared\Application\Queries\SiteFaviconQuery;
use Domain\Shared\Application\Queries\SiteLogoQuery;
use Domain\Shared\Application\Queries\WelcomePaletteQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Site appearance: recolour the landing page, the admin UI's accent colour, and the site logo without a code change or deploy. */
final class SiteAppearanceController
{
    use FlashesToast;

    public function __construct(
        private readonly WelcomePaletteQuery $palette,
        private readonly UpdateWelcomePaletteHandler $update,
        private readonly SiteLogoQuery $logo,
        private readonly UpdateSiteLogoHandler $updateLogo,
        private readonly SiteFaviconQuery $favicon,
        private readonly UpdateSiteFaviconHandler $updateFavicon,
        private readonly AdminThemeQuery $adminTheme,
        private readonly UpdateAdminThemeHandler $updateAdminTheme,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Settings/Appearance/Index', [
            'palette' => $this->palette->resolved(),
            'defaults' => WelcomePaletteQuery::defaults(),
            'logoUrl' => $this->logo->url(),
            'hasCustomLogo' => $this->logo->storedPath() !== null,
            'faviconUrl' => $this->favicon->url(),
            'hasCustomFavicon' => $this->favicon->storedPath() !== null,
            'adminThemeAccent' => $this->adminTheme->resolved(),
            'adminThemeDefault' => AdminThemeQuery::defaults(),
            'adminThemeSecondary' => $this->adminTheme->resolvedSecondary(),
            'adminThemeSecondaryDefault' => AdminThemeQuery::defaultSecondary(),
        ]);
    }

    public function update(UpdateWelcomePaletteRequest $request): RedirectResponse
    {
        $actor = app(ActorContext::class);

        $this->update->handle(new UpdateWelcomePaletteCommand($request->palette(), $actor->staffId->value));

        $this->flashSuccess('Landing page colours saved');

        return redirect()->back();
    }

    public function reset(): RedirectResponse
    {
        $actor = app(ActorContext::class);

        $this->update->handle(new UpdateWelcomePaletteCommand(null, $actor->staffId->value));

        $this->flashSuccess('Landing page colours reset to the original design');

        return redirect()->back();
    }

    /**
     * Writes directly into public/uploads/site — NOT storage/app/public via the
     * storage:link symlink. Several shared-hosting Apache configs disable
     * `FollowSymLinks`, which makes every file reached through that symlink 403
     * even though the symlink, the file, and its permissions are all otherwise
     * correct; a real file under the actual webroot sidesteps that entirely.
     */
    public function updateLogo(UpdateSiteLogoRequest $request): RedirectResponse
    {
        $actor = app(ActorContext::class);
        $file = $request->file('logo');
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();

        $file->move(public_path('uploads/site'), $filename);

        $this->updateLogo->handle(new UpdateSiteLogoCommand("uploads/site/{$filename}", $actor->staffId->value));

        $this->flashSuccess('Site logo updated');

        return redirect()->back();
    }

    public function resetLogo(): RedirectResponse
    {
        $actor = app(ActorContext::class);

        $this->updateLogo->handle(new UpdateSiteLogoCommand(null, $actor->staffId->value));

        $this->flashSuccess('Site logo reset to the default');

        return redirect()->back();
    }

    /** Same symlink-bypass reasoning as updateLogo() — see its docblock. */
    public function updateFavicon(UpdateSiteFaviconRequest $request): RedirectResponse
    {
        $actor = app(ActorContext::class);
        $file = $request->file('favicon');
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();

        $file->move(public_path('uploads/site'), $filename);

        $this->updateFavicon->handle(new UpdateSiteFaviconCommand("uploads/site/{$filename}", $actor->staffId->value));

        $this->flashSuccess('Favicon updated');

        return redirect()->back();
    }

    public function resetFavicon(): RedirectResponse
    {
        $actor = app(ActorContext::class);

        $this->updateFavicon->handle(new UpdateSiteFaviconCommand(null, $actor->staffId->value));

        $this->flashSuccess('Favicon reset to the default');

        return redirect()->back();
    }

    public function updateAdminTheme(UpdateAdminThemeRequest $request): RedirectResponse
    {
        $actor = app(ActorContext::class);

        $this->updateAdminTheme->handle(new UpdateAdminThemeCommand(
            accent: $request->string('accent')->toString(),
            updatedByStaffId: $actor->staffId->value,
            secondary: $request->filled('secondary') ? $request->string('secondary')->toString() : null,
        ));

        $this->flashSuccess('Admin theme colours saved');

        return redirect()->back();
    }

    public function resetAdminTheme(): RedirectResponse
    {
        $actor = app(ActorContext::class);

        $this->updateAdminTheme->handle(new UpdateAdminThemeCommand(null, $actor->staffId->value, null));

        $this->flashSuccess('Admin theme colours reset to the default');

        return redirect()->back();
    }
}
