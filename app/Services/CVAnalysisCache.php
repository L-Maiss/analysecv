<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;

class CVAnalysisCache
{
    private int $ttl = 86400; // 24 hours

    public function key(string $resumeText, bool $isPremium): string
    {
        $hash = hash('sha256', $resumeText);

        $type = $isPremium ? 'premium' : 'free';

        return "cv-analysis:v1:{$type}:{$hash}";
    }

    public function get(string $resumeText, bool $isPremium): ?array
    {
        $key = $this->key($resumeText, $isPremium);

        $cached = Redis::get($key);

        if (!$cached) {
            return null;
        }

        return json_decode($cached, true);
    }

    public function put(
        string $resumeText,
        bool $isPremium,
        array $result
    ): void {
        $key = $this->key($resumeText, $isPremium);

        Redis::setex(
            $key,
            $this->ttl,
            json_encode($result)
        );
    }
}