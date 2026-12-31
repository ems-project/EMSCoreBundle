<?php

declare(strict_types=1);

use EMS\CoreBundle\Controller\Wysiwyg\AjaxPasteController;
use EMS\CoreBundle\Controller\Wysiwyg\ImageCropController;
use EMS\CoreBundle\Controller\Wysiwyg\StylesetController;
use EMS\CoreBundle\Routes;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return function (RoutingConfigurator $routes): void {
    $routes->add('emsco_wysiwyg_styleset_iframe', '/styleset/iframe/{name}/{language}')
        ->controller([StylesetController::class, 'iframe'])
        ->methods(['GET']);

    $routes->add('emsco_wysiwyg_ajax_paste', '/ajax/{wysiwygProfileId}/paste')
        ->controller([AjaxPasteController::class, '__invoke'])
        ->methods(['POST']);

    $routes->add(Routes::WYSIWYG_IMAGE_CROP, '/image/crop')
        ->controller([ImageCropController::class, '__invoke'])
        ->methods(['GET', 'POST']);
};
