<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class CheckSitesCommand extends Command
{
    protected $signature = 'sites:check';
    protected $description = 'Verifica periodicamente se os sites estão online e envia alertas para o Discord.';

    public function handle()
    {
        $expectedIps = config('sites.expected_ips');
        $vhostsPath  = config('sites.vhosts_path');
        $webhook     = config('sites.discord_webhook');
        $domains     = config('sites.domains');

        $anyFailure = false;

        foreach ($domains as $domain) {
            $domain = trim($domain);
            if (!$domain) continue;

            $this->info("🔍 Verificando {$domain}...");

            $aRecords = $this->resolveDns($domain);
            $httpCheck = $this->httpCheck($domain);
            $vhostExists = $this->findVhost($domain, $vhostsPath);
            $cloudflare = $this->detectCloudflare($httpCheck['headers'] ?? [], $aRecords, $expectedIps);

            $okDnsPointing = count(array_intersect($aRecords, $expectedIps)) > 0;
            $okHttp        = $httpCheck['ok'];

            if (empty($aRecords)) {
                $summary  = 'DNS não resolve (NXDOMAIN ou timeout)';
                $severity = 'critical';
                $anyFailure = true;
            } elseif (!$okDnsPointing) {
                $summary  = 'DNS aponta para IPs não esperados: ' . implode(', ', $aRecords);
                $severity = 'warning';
                $anyFailure = true;
            } elseif (!$okHttp) {
                $summary  = 'HTTP falhou: ' . ($httpCheck['status'] ?? 'sem status');
                $severity = 'critical';
                $anyFailure = true;
            } else {
                $summary  = 'OK — domínio resolvido e HTTP respondendo.';
                $severity = 'info';
            }

            if ($cloudflare && !$okDnsPointing) {
                $summary .= ' (Proxy Cloudflare detectado / apontamento indireto)';
            }

            if (in_array($severity, ['critical', 'warning'])) {
                $payload = $this->makeDiscordPayload($domain, $summary, [
                    'a_records'  => $aRecords,
                    'http_status'=> $httpCheck['status'] ?? null,
                    'vhost'      => $vhostExists,
                    'cloudflare' => $cloudflare,
                ], $severity);

                $this->sendDiscord($webhook, $payload);
            }

            $this->line("→ {$summary}");
        }

        return $anyFailure ? Command::FAILURE : Command::SUCCESS;
    }

    private function resolveDns(string $domain): array
    {
        try {
            $records = dns_get_record($domain, DNS_A);
            return array_values(array_unique(array_map(function($r) { return $r['ip'] ?? null; }, array_filter($records))));
        } catch (\Exception $e) {
            return [];
        }
    }

    private function httpCheck(string $domain): array
    {
        $url = "http://{$domain}";
        try {
            $response = Http::timeout(10)->withHeaders([
                'User-Agent' => 'SiteChecker/1.0'
            ])->get($url);

            return [
                'ok' => $response->successful() || $response->status() >= 300 && $response->status() < 400,
                'status' => $response->status(),
                'headers' => $response->headers(),
            ];
        } catch (\Exception $e) {
            return [
                'ok' => false,
                'status' => null,
                'error' => $e->getMessage(),
                'headers' => [],
            ];
        }
    }

    private function findVhost(string $domain, string $vhostsPath): bool
    {
        if (!is_dir($vhostsPath)) return false;

        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($vhostsPath));
        foreach ($it as $file) {
            if ($file->isFile()) {
                $content = @file_get_contents($file->getPathname());
                if ($content !== false && strpos($content, $domain) !== false) {
                    return true;
                }
            }
        }
        return false;
    }

    private function detectCloudflare(array $headers, array $resolvedIps, array $expectedIps): bool
    {
        foreach ($headers as $key => $value) {
            $keyLower = strtolower($key);
            if ($keyLower === 'server' && stripos(implode(' ', (array) $value), 'cloudflare') !== false) {
                return true;
            }
            if ($keyLower === 'cf-ray') {
                return true;
            }
        }
        if (!empty($resolvedIps) && count(array_intersect($resolvedIps, $expectedIps)) === 0) {
            return true;
        }
        return false;
    }

   private function makeDiscordPayload(string $domain, string $summary, array $details, string $severity): array
    {
    // Define cor do embed: vermelho para critical, amarelo para warning, azul para info
    $color = match ($severity) {
        'critical' => 0xFF0000,  // vermelho
        'warning' => 0xFFFF00,   // amarelo
        default => 0x3498DB,     // azul
    };

    // Campos extras no embed para dar mais detalhes
    $fields = [
        [
            'name' => 'IPs Esperados',
            'value' => implode(', ', config('sites.expected_ips')),
            'inline' => true,
        ],
        [
            'name' => 'IPs Atuais',
            'value' => implode(', ', $details['a_records'] ?? ['nenhum']),
            'inline' => true,
        ],
        [
            'name' => 'HTTP Status',
            'value' => (string) ($details['http_status'] ?? 'N/A'),
            'inline' => true,
        ],
        [
            'name' => 'Vhost Presente',
            'value' => $details['vhost'] ? 'Sim' : 'Não',
            'inline' => true,
        ],
        [
            'name' => 'Cloudflare Detectado',
            'value' => $details['cloudflare'] ? 'Sim' : 'Não',
            'inline' => true,
        ],
    ];

    return [
        'content' => "**Alerta de domínio:** {$domain}\n**Status:** {$severity}\n{$summary}",
        'embeds' => [[
            'title' => "Detalhes do problema em {$domain}",
            'description' => $summary,
            'color' => $color,
            'fields' => $fields,
            'timestamp' => now()->toIso8601String(),
        ]],
    ];
}

    private function sendDiscord(string $webhook, array $payload): void
    {
        if (empty($webhook)) {
            $this->warn('⚠ Webhook do Discord não configurado. Payload impresso no log.');
            logger()->info('discord_payload', $payload);
            return;
        }

        try {
            Http::timeout(10)->post($webhook, $payload);
        } catch (\Exception $e) {
            $this->error('Erro ao enviar webhook: ' . $e->getMessage());
        }
    }
}
