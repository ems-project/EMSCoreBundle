<?php

declare(strict_types=1);

use EMS\CoreBundle\Controller\Wysiwyg\AjaxPasteController;
use EMS\CoreBundle\Controller\Wysiwyg\StylesetController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return function (RoutingConfigurator $routes): void {
    // Styleset
    $routes->add('emsco_wysiwyg_styleset_iframe', '/styleset/iframe/{name}/{language}')
        ->controller([StylesetController::class, 'iframe'])
        ->methods(['GET']);

    // AJAX Paste
    $routes->add('emsco_wysiwyg_ajax_paste', '/ajax/{wysiwygProfileId}/paste')
        ->controller([AjaxPasteController::class, '__invoke'])
        ->methods(['POST']);
};
