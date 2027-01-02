<?php

namespace App\Funcionalidades\Integracoes;

/** Resolve um hostname para endereços IP antes de permitir conexão de saída (anti-SSRF). */
class ResolverEnderecos
{
    /** @return list<string> */
    public function resolver(string $host): array
    {
        $ips = [];
        $a = @gethostbynamel($host);
        if (is_array($a)) {
            $ips = array_merge($ips, $a);
        }
        $records = @dns_get_record($host, DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
