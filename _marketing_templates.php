<?php
/**
 * _marketing_templates.php — Registro central de plantillas, formatos y variantes
 *                            para el generador de publicaciones de Instagram de Arrabbiata.
 *
 * Fuente única de verdad compartida entre la interfaz JS y la validación PHP.
 */

declare(strict_types=1);

if (!function_exists('rrbbMarketingGetFormats')) {
    function rrbbMarketingGetFormats(): array {
        return [
            'story' => [
                'id'     => 'story',
                'label'  => 'Story',
                'ratio'  => '9:16',
                'width'  => 1080,
                'height' => 1920,
                'file'   => 'story',
            ],
            'feed' => [
                'id'     => 'feed',
                'label'  => 'Feed vertical',
                'ratio'  => '4:5',
                'width'  => 1080,
                'height' => 1350,
                'file'   => 'feed-4x5',
            ],
            'square' => [
                'id'     => 'square',
                'label'  => 'Cuadrado',
                'ratio'  => '1:1',
                'width'  => 1080,
                'height' => 1080,
                'file'   => 'square',
            ],
        ];
    }
}

if (!function_exists('rrbbMarketingGetTemplates')) {
    function rrbbMarketingGetTemplates(): array {
        return [
            'hero' => [
                'id'           => 'hero',
                'label'        => 'Foto protagonista',
                'description'  => 'Fotografía a pantalla completa, título protagonista y descripción breve.',
                'default_show' => ['description' => true, 'ingredients' => false],
            ],
            'editorial' => [
                'id'           => 'editorial',
                'label'        => 'Banda editorial',
                'description'  => 'Fotografía dominante con banda tipográfica inferior, edición y descripción breve de carta.',
                'default_show' => ['description' => true, 'ingredients' => false],
            ],
            'ingredients' => [
                'id'           => 'ingredients',
                'label'        => 'Con ingredientes',
                'description'  => 'Fotografía amplia acompañada por lista limpia de ingredientes y descripción breve.',
                'default_show' => ['description' => false, 'ingredients' => true],
            ],
        ];
    }
}

if (!function_exists('rrbbMarketingGetColorVariants')) {
    function rrbbMarketingGetColorVariants(): array {
        return [
            'dark' => [
                'id'     => 'dark',
                'label'  => 'Oscura',
                'accent' => '#CC1414',
                'bg'     => '#2B1A0A',
                'text'   => '#F8F6F2',
                'muted'  => '#F0E6D0',
                'chip'   => '#D4B483',
            ],
            'cream' => [
                'id'     => 'cream',
                'label'  => 'Crema',
                'accent' => '#CC1414',
                'bg'     => '#F0E6D0',
                'text'   => '#2B1A0A',
                'muted'  => '#5B4331',
                'chip'   => '#CC1414',
            ],
            'red' => [
                'id'     => 'red',
                'label'  => 'Rojo Arrabbiata',
                'accent' => '#F0E6D0',
                'bg'     => '#CC1414',
                'text'   => '#F8F6F2',
                'muted'  => '#F0E6D0',
                'chip'   => '#D4B483',
            ],
        ];
    }
}

if (!function_exists('rrbbMarketingGetPalette')) {
    function rrbbMarketingGetPalette(): array {
        return [
            'red'        => '#CC1414',
            'cream'      => '#F0E6D0',
            'brown'      => '#2B1A0A',
            'ochre'      => '#D4B483',
            'warm_white' => '#F8F6F2',
        ];
    }
}

if (!function_exists('rrbbMarketingDefaultLogoUrl')) {
    function rrbbMarketingDefaultLogoUrl(): string {
        return '/Uploads/logolindo.png';
    }
}

if (!function_exists('rrbbMarketingGetFrontendManifest')) {
    function rrbbMarketingGetFrontendManifest(): array {
        return [
            'formats'       => array_values(rrbbMarketingGetFormats()),
            'templates'     => array_values(rrbbMarketingGetTemplates()),
            'colorVariants' => array_values(rrbbMarketingGetColorVariants()),
            'palette'       => rrbbMarketingGetPalette(),
            'defaultLogo'   => rrbbMarketingDefaultLogoUrl(),
            'defaultCta'    => 'arrabbiata.com.ar',
            'defaults'      => [
                'template_id'   => 'hero',
                'format'        => 'story',
                'color_variant' => 'dark',
                'output_mime'   => 'image/png',
                'jpg_quality'   => 0.92,
                'show'          => [
                    'logo'        => true,
                    'edition'     => true,
                    'subtitle'    => true,
                    'description' => true,
                    'ingredients' => true,
                    'price'       => false,
                    'cta'         => true,
                ],
                'photo'         => [
                    'zoom' => 1.0,
                    'panX' => 0.0,
                    'panY' => 0.0,
                ],
                'effects'       => [
                    'brightness'  => 100,
                    'contrast'    => 100,
                    'saturation'  => 100,
                    'warmth'      => 0,
                    'vignette'    => 0,
                    'editorial'   => 0,
                    'scrim'       => 62,
                ],
            ],
        ];
    }
}
