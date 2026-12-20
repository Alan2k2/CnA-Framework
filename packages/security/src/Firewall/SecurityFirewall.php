<?php

declare(strict_types=1);

namespace CnA\Security\Firewall;

use CnA\Contracts\Exceptions\SecurityException;
use CnA\Contracts\Http\RequestInterface;

/**
 * Zero-dependency Web Application Firewall (WAF) inspecting URI, query, headers, and body
 * for SQLi, XSS, Path Traversal, Command Injection, XXE, Null-Bytes, and DoS payloads.
 */
class SecurityFirewall
{
    /** @var array<string> */
    protected array $ipDenylist = [];

    /** @var array<string> */
    protected array $ipAllowlist = [];

    protected int $maxPayloadBytes = 2097152; // 2 MB default

    /** @var array<string, string> */
    protected static array $rules = [
        'sqli' => '/(\bunion\b.+\bselect\b|\bselect\b.+\bfrom\b.+\bwhere\b|\bdrop\s+table\b|\binsert\s+into\b|\bdelete\s+from\b|\bor\s+1\s*=\s*1\b|\bsleep\s*\(\s*\d+\s*\)|\bbenchmark\s*\()/i',
        'xss' => '/(<\s*script\b|javascript\s*:|on(error|load|click|mouseover|focus)\s*=|<\s*iframe\b|<\s*object\b|<\s*embed\b|document\.cookie)/i',
        'path_traversal' => '/(\.\.[\/\\\\]|%2e%2e[%2f%5c\/\\\\]|\/etc\/passwd|\/etc\/shadow|boot\.ini|win\.ini)/i',
        'command_injection' => '/([;&|`]\s*(cat|ls|whoami|id|uname|curl|wget|nc|bash|sh|powershell|cmd)\b|\$\([^)]+\))/i',
        'xxe' => '/(<!ENTITY\b|<!DOCTYPE[^>]+SYSTEM\b)/i',
        'null_byte' => '/(\x00|%00)/i',
    ];

    public function __construct(
        array $ipDenylist = [],
        array $ipAllowlist = [],
        int $maxPayloadBytes = 2097152
    ) {
        $this->ipDenylist = $ipDenylist;
        $this->ipAllowlist = $ipAllowlist;
        $this->maxPayloadBytes = max(1024, $maxPayloadBytes);
    }

    public function blockIp(string $ip): static
    {
        if (!in_array($ip, $this->ipDenylist, true)) {
            $this->ipDenylist[] = $ip;
        }
        return $this;
    }

    /**
     * Inspect an incoming request and return threat details, or null if clean.
     *
     * @return array{rule: string, location: string, sample: string}|null
     */
    public function inspect(RequestInterface $request, ?string $clientIp = null): ?array
    {
        if ($clientIp !== null && $clientIp !== '') {
            if (!empty($this->ipAllowlist) && in_array($clientIp, $this->ipAllowlist, true)) {
                return null;
            }
            if (in_array($clientIp, $this->ipDenylist, true)) {
                return ['rule' => 'ip_blocked', 'location' => 'client_ip', 'sample' => $clientIp];
            }
        }

        // Check raw URI & query string
        $uri = $request->uri();
        if ($hit = $this->matchRules($uri, 'uri')) {
            return $hit;
        }

        // Check query and body parameters recursively
        $allInput = $request->all();
        $serialized = json_encode($allInput) ?: '';
        if (strlen($serialized) > $this->maxPayloadBytes) {
            return ['rule' => 'payload_too_large', 'location' => 'body', 'sample' => strlen($serialized) . ' bytes'];
        }

        if ($hit = $this->inspectArray($allInput, 'input')) {
            return $hit;
        }

        // Check suspicious headers (User-Agent, Referer, X-Forwarded-Host)
        foreach (['user-agent', 'referer', 'x-forwarded-host'] as $hdr) {
            $val = (string) ($request->header($hdr) ?? '');
            if ($val !== '' && ($hit = $this->matchRules($val, "header:{$hdr}"))) {
                return $hit;
            }
        }

        return null;
    }

    /**
     * Inspect and throw SecurityException (HTTP 403) immediately if any threat is detected.
     */
    public function enforce(RequestInterface $request, ?string $clientIp = null): void
    {
        $threat = $this->inspect($request, $clientIp);
        if ($threat !== null) {
            throw new SecurityException(
                "WAF blocked request: [{$threat['rule']}] detected in {$threat['location']}.",
                403
            );
        }
    }

    protected function inspectArray(array $data, string $prefix): ?array
    {
        foreach ($data as $key => $val) {
            $loc = "{$prefix}.{$key}";
            if (is_string($val)) {
                if ($hit = $this->matchRules($val, $loc)) {
                    return $hit;
                }
            } elseif (is_array($val)) {
                if ($hit = $this->inspectArray($val, $loc)) {
                    return $hit;
                }
            }
        }
        return null;
    }

    protected function matchRules(string $value, string $location): ?array
    {
        $decoded = urldecode($value);
        foreach (static::$rules as $name => $pattern) {
            if (preg_match($pattern, $value) === 1 || preg_match($pattern, $decoded) === 1) {
                return [
                    'rule' => $name,
                    'location' => $location,
                    'sample' => substr($value, 0, 80),
                ];
            }
        }
        return null;
    }
}
