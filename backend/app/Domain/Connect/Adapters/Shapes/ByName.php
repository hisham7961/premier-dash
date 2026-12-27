<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

/**
 * To which kind of cost a service of a cloud belongs, by words in its name. Clouds name some hundreds of services and
 * no kinds. What no word fits is told as other, never as the nearest one.
 */
final class ByName
{
    /** The first that fits holds, so the narrower words stand first. */
    private const KINDS = [
        'support' => ['support'],
        'ai' => ['bedrock', 'sagemaker', 'vertex', 'openai', 'cognitive', 'foundry', 'machine learning', 'gemini', 'workers ai', 'textract', 'rekognition', 'genai'],
        'database' => ['database', 'dynamodb', 'elasticache', 'redshift', 'documentdb', 'neptune', 'memorydb', 'sql', 'spanner', 'bigtable', 'firestore', 'memorystore', 'redis', 'cosmos', 'mongodb', 'postgres', 'mysql', 'valkey', 'kafka'],
        'storage' => ['storage', 'block store', 'file system', 'glacier', 'backup', 'spaces', 'volume', 'snapshot', 'r2', 'files'],
        'network' => ['cloudfront', 'cdn', 'route 53', 'dns', 'load balanc', 'virtual private cloud', 'virtual network', 'data transfer', 'bandwidth', 'api gateway', 'vpn', 'networking', 'floating ip', 'primary ip', 'argo', 'zone'],
        'compute' => ['compute', 'ec2', 'lambda', 'container', 'kubernetes', 'lightsail', 'fargate', 'virtual machine', 'app service', 'functions', 'cloud run', 'droplet', 'gpu', 'app platform', 'workers', 'server'],
        'tool' => ['cloudwatch', 'monitor', 'logging', 'log analytics', 'key management', 'key vault', 'secrets', 'codebuild', 'actions', 'registry', 'config'],
    ];

    public static function of(string $name): string
    {
        $name = mb_strtolower($name);

        foreach (self::KINDS as $kind => $words) {
            foreach ($words as $word) {
                if (preg_match('/(?<![a-z0-9])'.preg_quote($word, '/').'/', $name) === 1) {
                    return $kind;
                }
            }
        }

        return 'other';
    }
}
