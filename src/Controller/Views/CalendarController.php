<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Controller\Views;

use Elastica\Query\AbstractQuery;
use Elastica\Query\BoolQuery;
use Elastica\Query\Nested;
use Elastica\Query\Range;
use EMS\CommonBundle\Contracts\Log\LocalizedLoggerInterface;
use EMS\CommonBundle\Elasticsearch\Document\DocumentInterface;
use EMS\CommonBundle\Elasticsearch\Response\Response as EmsResponse;
use EMS\CommonBundle\Helper\EmsFields;
use EMS\CommonBundle\Service\ElasticaService;
use EMS\CoreBundle\Core\UI\FlashMessageLogger;
use EMS\CoreBundle\Entity\FieldType;
use EMS\CoreBundle\Entity\Form\Search;
use EMS\CoreBundle\Entity\View;
use EMS\CoreBundle\Form\Form\SearchFormType;
use EMS\CoreBundle\Routes;
use EMS\CoreBundle\Service\DataService;
use EMS\CoreBundle\Service\Revision\RevisionService;
use EMS\CoreBundle\Service\SearchService;
use EMS\Helpers\Standard\Color;
use EMS\Helpers\Standard\DateTime;
use EMS\Helpers\Standard\Type;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function Symfony\Component\Translation\t;

class CalendarController extends AbstractController
{
    public function __construct(
        private readonly LocalizedLoggerInterface $logger,
        private readonly ElasticaService $elasticaService,
        private readonly DataService $dataService,
        private readonly RevisionService $revisionService,
        private readonly SearchService $searchService,
        private readonly FlashMessageLogger $flashMessageLogger,
    ) {
    }

    public function update(View $view, Request $request): Response
    {
        try {
            $ouuid = Type::string($request->request->get('ouuid'));
            $type = $view->getContentType()->getName();
            $revision = $this->dataService->initNewDraft($type, $ouuid);

            $rawData = $revision->getRawData();
            $field = $view->getContentType()->getFieldType()->get('ems_'.$view->getOptions()['dateRangeField']);

            $from = new \DateTime(Type::string($request->request->get('start')));
            $to = $request->request->get('end', false);
            if (!$to) {
                $to = clone $from;
                $to->add(new \DateInterval('PT23H59M'));
            } else {
                $to = new \DateTime(Type::string($to));
            }

            $input = [
                $field->getMappingOptions()['fromDateMachineName'] => $from->format('c'),
                $field->getMappingOptions()['toDateMachineName'] => $to->format('c'),
            ];

            if ($field->getMappingOptions()['nested']) {
                $rawData[$field->getName()] = $input;
            } else {
                $rawData = \array_merge($rawData, $input);
            }

            $revision->setRawData($rawData);
            $this->dataService->finalizeDraft($revision);

            return $this->flashMessageLogger->buildJsonResponse([
                'success' => true,
            ]);
        } catch (\Exception $exception) {
            $this->logger->messageError(t('message.action_error', [
                'error_message' => $exception->getMessage(),
            ], 'emsco-core'), [
                EmsFields::LOG_EXCEPTION_FIELD => $exception,
            ]);

            return $this->flashMessageLogger->buildJsonResponse([
                'success' => false,
            ]);
        }
    }

    public function search(View $view, Request $request): Response
    {
        $contentType = $view->getContentType();
        $field = $contentType->getFieldType()->get('ems_'.$view->getOptions()['dateRangeField']);

        $search = new Search();
        $search->setEnvironments([$contentType->giveEnvironment()->getName()]);
        $search->setContentTypes([$contentType->getName()]);

        $form = $this->createForm(SearchFormType::class, $search, [
            'method' => 'GET',
            'light' => true,
        ]);
        $form->handleRequest($request);

        $commonSearch = $this->searchService->generateSearch($search);
        $commonSearch->setQuery($this->addDateRangeQuery(
            $commonSearch->getQuery(),
            $field,
            DateTime::create(Type::string($request->query->get('from'))),
            DateTime::create(Type::string($request->query->get('to'))),
        ));
        $commonSearch->setSize(1000);

        $response = EmsResponse::fromResultSet($this->elasticaService->search($commonSearch));

        $events = [];
        foreach ($response->getDocuments() as $document) {
            $events[] = $this->createEvent($view, $field, $document);
        }

        return $this->flashMessageLogger->buildJsonResponse([
            'success' => true,
            'events' => $events,
        ]);
    }

    /**
     * @param AbstractQuery|array<mixed>|null $query
     */
    private function addDateRangeQuery(AbstractQuery|array|null $query, FieldType $field, \DateTimeImmutable $from, \DateTimeImmutable $to): BoolQuery
    {
        $boolQuery = $query instanceof BoolQuery ? $query : new BoolQuery();
        if ($query instanceof AbstractQuery && $query !== $boolQuery) {
            $boolQuery->addMust($query);
        }

        $prefix = $field->getMappingOption('nested', false) ? $field->getName().'.' : '';
        $rangeQuery = new BoolQuery()
            ->addMust(new Range($prefix.$field->getMappingOption('fromDateMachineName'), ['lte' => $to->format(\DateTimeInterface::ATOM)]))
            ->addMust(new Range($prefix.$field->getMappingOption('toDateMachineName'), ['gte' => $from->format(\DateTimeInterface::ATOM)]));

        if ('' !== $prefix) {
            $rangeQuery = new Nested()->setPath($field->getName())->setQuery($rangeQuery);
        }

        return $boolQuery->addMust($rangeQuery);
    }

    /**
     * @return array<string, mixed>
     */
    private function createEvent(View $view, FieldType $field, DocumentInterface $document): array
    {
        $contentType = $view->getContentType();
        $source = $document->getSource();
        $dateRange = $field->getMappingOption('nested', false) ? ($source[$field->getName()] ?? []) : $source;

        $event = [
            'id' => $document->getOuuid(),
            'title' => $this->revisionService->display($document),
            'url' => $this->generateUrl(Routes::VIEW_REVISIONS, [
                'type' => $contentType->getName(),
                'ouuid' => $document->getOuuid(),
            ]),
            'start' => $dateRange[$field->getMappingOption('fromDateMachineName')] ?? null,
            'end' => $dateRange[$field->getMappingOption('toDateMachineName')] ?? null,
            'allDay' => !$field->getDisplayOption('timePicker', false),
        ];

        if ($contentType->hasColorField() && isset($source[$contentType->giveColorField()])) {
            $color = new Color(Type::string($source[$contentType->giveColorField()]));
            $black = new Color('#000000');
            $white = new Color('#ffffff');

            $event['backgroundColor'] = $color->getRGB();
            $event['borderColor'] = $color->getRGB();
            $event['textColor'] = $color->contrastRatio($black) > $color->contrastRatio($white) ? $black->getRGB() : $white->getRGB();
        }

        return $event;
    }
}
