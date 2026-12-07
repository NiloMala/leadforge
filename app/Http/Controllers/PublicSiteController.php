<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Site;
use App\Models\SiteVisit;
use App\Models\Workspace;
use App\Services\AuditLogger;
use App\Sites\SubdomainGenerator;
use App\Sites\TemplateRegistry;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Entrega publica dos sites de proposta. Nao usa sessao, cookies nem JavaScript. */
class PublicSiteController extends Controller
{
    public function show(Request $request, string $subdomain): Response
    {
        [$site, $workspace] = $this->resolve($subdomain);
        $preview = $this->isPreview($request, $site);
        abort_unless($preview || $this->isLive($site, $workspace), 404);

        $company = $this->company($site);
        $template = TemplateRegistry::get($site->template_key);

        if (! $preview && ! $this->isBot($request)) {
            $this->recordVisit($request, $site, $workspace);
        }

        $html = view(TemplateRegistry::view($site->template_key), [
            'site' => $site,
            'c' => $site->content,
            'palette' => $template['palette'],
            'preview' => $preview,
            'optOutUrl' => $site->url.'/descadastrar',
            'senderWhatsapp' => $this->senderWhatsapp($site),
            'companyName' => $company?->name ?? ($site->content['name'] ?? ''),
        ])->render();

        return $this->secure(response($html));
    }

    public function robots(string $subdomain): Response
    {
        return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']);
    }

    public function optOutForm(string $subdomain): Response
    {
        [$site, $workspace] = $this->resolve($subdomain);
        abort_unless($this->isLive($site, $workspace), 404);

        return $this->secure(response(view('sites.optout', ['site' => $site, 'done' => false, 'name' => $site->content['name'] ?? ''])->render()));
    }

    public function optOut(Request $request, string $subdomain): Response
    {
        [$site, $workspace] = $this->resolve($subdomain);
        abort_unless($this->isLive($site, $workspace), 404);

        app(CurrentWorkspace::class)->run($workspace, function () use ($site) {
            $company = Company::query()->find($site->company_id);
            if ($company !== null) {
                $company->forceFill(['do_not_contact' => true, 'do_not_contact_at' => $company->do_not_contact_at ?? now()])->save();
            }
            Site::query()->where('company_id', $site->company_id)->whereIn('status', ['draft', 'published'])
                ->update(['status' => 'unpublished', 'unpublished_at' => now()]);
            app(AuditLogger::class)->record('company.opted_out', $company, ['via' => 'public_site', 'site_id' => $site->id]);
        });

        return $this->secure(response(view('sites.optout', ['site' => $site, 'done' => true, 'name' => $site->content['name'] ?? ''])->render()));
    }

    /** @return array{0:Site,1:Workspace} */
    private function resolve(string $subdomain): array
    {
        abort_if(SubdomainGenerator::isReserved($subdomain), 404);
        $site = Site::withoutGlobalScopes()->where('subdomain', $subdomain)->first();
        abort_if($site === null || $site->status === 'removed', 404);
        $workspace = Workspace::query()->find($site->workspace_id);
        abort_if($workspace === null, 404);

        return [$site, $workspace];
    }

    private function isPreview(Request $request, Site $site): bool
    {
        $token = (string) $request->query('preview', '');

        return $token !== '' && hash_equals($site->preview_token, $token);
    }

    private function isLive(Site $site, Workspace $workspace): bool
    {
        if ($site->status !== 'published' || $workspace->status !== 'active') {
            return false;
        }
        $company = $this->company($site);

        return $company !== null && ! $company->do_not_contact;
    }

    private function company(Site $site): ?Company
    {
        return Company::withoutGlobalScopes()->where('workspace_id', $site->workspace_id)->find($site->company_id);
    }

    private function senderWhatsapp(Site $site): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $site->sender_phone);
        if ($digits === '' || $digits === null) {
            return null;
        }
        if (strlen($digits) <= 11) {
            $digits = '55'.$digits;
        }

        return preg_match('/^55\d{10,11}$/', $digits) ? $digits : null;
    }

    private function isBot(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent === '' || preg_match(config('leadforge.sites.bot_user_agents'), $agent) === 1;
    }

    private function recordVisit(Request $request, Site $site, Workspace $workspace): void
    {
        $hash = hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), (string) config('app.key'));
        $since = now()->subMinutes((int) config('leadforge.sites.visit_dedupe_minutes', 30));

        app(CurrentWorkspace::class)->run($workspace, function () use ($site, $request, $hash, $since) {
            if (SiteVisit::query()->where('site_id', $site->id)->where('visitor_hash', $hash)->where('visited_at', '>=', $since)->exists()) {
                return;
            }
            SiteVisit::create([
                'site_id' => $site->id,
                'visitor_hash' => $hash,
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 160),
                'referrer' => mb_substr((string) $request->headers->get('referer'), 0, 190) ?: null,
                'visited_at' => now(),
            ]);
            Site::query()->whereKey($site->id)->update([
                'views_count' => DB::raw('views_count + 1'),
                'first_viewed_at' => $site->first_viewed_at ?? now(),
                'last_viewed_at' => now(),
            ]);
        });
    }

    private function secure(Response $response): Response
    {
        $app = config('leadforge.sites.scheme').'://'.config('leadforge.sites.app_host');

        return $response->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data: https:; media-src 'self'; frame-src https://www.google.com; form-action 'self'; base-uri 'none'; frame-ancestors 'self' {$app}",
        ]);
    }
}
