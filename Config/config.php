<?php

declare(strict_types=1);

return [
    'name'        => 'Remote Content',
    'description' => 'Replaces email tokens with HTML fetched from a remote URL.',
    'author'      => 'OpenAI Codex',
    'version'     => '1.0.0',
    'services'    => [
        'integrations' => [
            'mautic.integration.remotecontent' => [
                'class'     => \MauticPlugin\RemoteContentBundle\Integration\RemoteContentIntegration::class,
                'arguments' => [
                    'event_dispatcher',
                    'mautic.helper.cache_storage',
                    'doctrine.orm.entity_manager',
                    'request_stack',
                    'router',
                    'translator',
                    'monolog.logger.mautic',
                    'mautic.helper.encryption',
                    'mautic.lead.model.lead',
                    'mautic.lead.model.company',
                    'mautic.helper.paths',
                    'mautic.core.model.notification',
                    'mautic.lead.model.field',
                    'mautic.plugin.model.integration_entity',
                    'mautic.lead.model.dnc',
                    'mautic.lead.field.fields_with_unique_identifier',
                ],
            ],
        ],
        'other' => [
            'remotecontent.config' => [
                'class'     => \MauticPlugin\RemoteContentBundle\Integration\Config::class,
                'arguments' => [
                    'mautic.integrations.helper',
                ],
            ],
        ],
        'events' => [
            'martechnotes.remotecontent.subscriber' => [
                'class' => \MauticPlugin\RemoteContentBundle\EventListener\EmailSubscriber::class,
                'arguments' => [
                    'remotecontent.config',
                ],
            ],
        ],
    ],
];
