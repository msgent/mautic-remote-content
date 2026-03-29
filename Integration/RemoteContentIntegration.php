<?php

declare(strict_types=1);

namespace MauticPlugin\RemoteContentBundle\Integration;

use Mautic\CoreBundle\Form\Type\YesNoButtonGroupType;
use Mautic\PluginBundle\Integration\AbstractIntegration;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;

class RemoteContentIntegration extends AbstractIntegration
{
    public const NAME = 'RemoteContent';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getDisplayName(): string
    {
        return 'Remote Content';
    }

    public function getIcon()
    {
        return 'plugins/RemoteContentBundle/Assets/img/remotecontent.png';
    }

    public function getAuthenticationType()
    {
        return 'none';
    }

    public function getRequiredKeyFields(): array
    {
        return [];
    }

    public function getSupportedFeatures()
    {
        return [];
    }

    public function getFormSettings(): array
    {
        return [
            'requires_callback'      => false,
            'requires_authorization' => false,
        ];
    }

    public function appendToForm(&$builder, $data, $formArea): void
    {
        if ('features' !== $formArea) {
            return;
        }

        if (!$builder instanceof FormBuilderInterface) {
            return;
        }

        $featureSettings = $data['featureSettings'] ?? $data['feature_settings'] ?? [];

        $builder->add('cache_enabled', YesNoButtonGroupType::class, [
            'label'    => 'Enable persistent cache',
            'required' => false,
            'data'     => array_key_exists('cache_enabled', $featureSettings) ? (bool) $featureSettings['cache_enabled'] : true,
        ]);

        $builder->add('cache_ttl', IntegerType::class, [
            'label'    => 'Cache TTL in seconds',
            'required' => false,
            'data'     => isset($featureSettings['cache_ttl']) ? (int) $featureSettings['cache_ttl'] : 600,
            'attr'     => [
                'class' => 'form-control',
                'min'   => 0,
            ],
        ]);
    }
}
