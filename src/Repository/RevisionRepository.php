<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Query\QueryBuilder as DBALQueryBuilder;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use EMS\CommonBundle\Common\EMSLink;
use EMS\CoreBundle\Core\ContentType\Version\VersionFields;
use EMS\CoreBundle\Core\Revision\Task\TaskStatus;
use EMS\CoreBundle\Entity\ContentType;
use EMS\CoreBundle\Entity\Environment;
use EMS\CoreBundle\Entity\Release;
use EMS\CoreBundle\Entity\Revision;
use Ramsey\Uuid\UuidInterface;

/**
 * @extends ServiceEntityRepository<Revision>
 *
 * @method Revision|null find($id, $lockMode = null, $lockVersion = null)
 * @method Revision|null findOneBy(mixed[] $criteria, mixed[] $orderBy = null)
 * @method Revision[]    findBy(mixed[] $criteria, mixed[] $orderBy = null, $limit = null, $offset = null)
 */
class RevisionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Revision::class);
    }

    public function findRevision(string $ouuid, ?string $contentTypeName = null, ?\DateTimeInterface $dateTime = null): ?Revision
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->addSelect('c')
            ->join('r.contentType', 'c')
            ->andWhere($qb->expr()->eq('r.ouuid', ':ouuid'))
            ->setParameter('ouuid', $ouuid)
            ->orderBy('r.startTime', \SortDirection::Descending)
            ->setMaxResults(1);

        if ($contentTypeName) {
            $qb
                ->andWhere($qb->expr()->eq('c.name', ':content_type_name'))
                ->setParameter('content_type_name', $contentTypeName);
        }

        if (null === $dateTime) {
            $qb->andWhere($qb->expr()->isNull('r.endTime'));
        } else {
            $format = $this->getEntityManager()->getConnection()->getDatabasePlatform()->getDateTimeFormatString();
            $qb
                ->andWhere($qb->expr()->lte('r.startTime', ':dateTime'))
                ->andWhere($qb->expr()->gte('r.endTime', ':dateTime'))
                ->setParameter('dateTime', $dateTime->format($format));
        }

        $result = $qb->getQuery()->getResult();

        return isset($result[0]) && $result[0] instanceof Revision ? $result[0] : null;
    }

    /**
     * @param array<mixed> $search
     */
    public function search(array $search): QueryBuilder
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->join('r.contentType', 'c')
            ->join('c.environment', 'e');

        if (isset($search['ouuid'])) {
            $qb->andWhere($qb->expr()->eq('r.ouuid', ':ouuid'))->setParameter('ouuid', $search['ouuid']);
        }
        if (isset($search['contentType'])) {
            $qb->andWhere($qb->expr()->eq('r.contentType', ':contentType'))->setParameter('contentType', $search['contentType']);
        }
        if (isset($search['contentTypeName'])) {
            $qb->andWhere($qb->expr()->eq('c.name', ':contentTypeName'))->setParameter('contentTypeName', $search['contentTypeName']);
        }
        if (isset($search['modifiedBefore'])) {
            $qb->andWhere($qb->expr()->lt('r.modified', ':modified'))->setParameter('modified', $search['modifiedBefore']);
        }
        if (isset($search['lockBy'])) {
            $qb->andWhere($qb->expr()->eq('r.lockBy', ':lock_by'))->setParameter('lock_by', $search['lockBy']);
        }
        if (isset($search['archived'])) {
            $qb->andWhere($qb->expr()->eq('r.archived', ':archived'))->setParameter('archived', $search['archived']);
        }
        if (isset($search['deleted'])) {
            $qb->andWhere($qb->expr()->eq('r.deleted', ':deleted'))->setParameter('deleted', $search['deleted']);
        }
        if (\array_key_exists('endTime', $search)) {
            if (null === $search['endTime']) {
                $qb->andWhere($qb->expr()->isNull('r.endTime'));
            } else {
                $qb->andWhere($qb->expr()->lt('r.endTime', ':endTime'))->setParameter('endTime', $search['endTime']);
            }
        }

        return $qb;
    }

    /**
     * @param string[] $ouuids
     */
    public function searchByEnvironmentOuuids(Environment $environment, array $ouuids): QueryBuilder
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->addSelect('ce, c, er, e')
            ->join('r.contentType', 'c')
            ->join('c.environment', 'ce')
            ->join('r.environmentRevisions', 'er')
            ->join('er.environment', 'e')
            ->andWhere($qb->expr()->in('r.ouuid', ':ouuids'))
            ->andWhere($qb->expr()->isNull('er.deleted'))
            ->andWhere($qb->expr()->eq('er.environment', ':environment'))
            ->setParameters(new ArrayCollection([
                new Parameter('environment', $environment),
                new Parameter('ouuids', $ouuids, ArrayParameterType::STRING),
            ]));

        return $qb;
    }

    public function save(Revision $revision): void
    {
        $this->getEntityManager()->persist($revision);
        $this->getEntityManager()->flush();
    }

    /**
     * @return Paginator<Revision>
     */
    public function getRevisionsPaginatorPerEnvironment(Environment $env, int $page = 0): Paginator
    {
        $qb = $this->createQueryBuilder('r');
        $qb->join('r.environmentRevisions', 'er')
        ->where('er.environment = :env')
        ->andWhere($qb->expr()->isNull('er.deleted'))
        // ->andWhere($qb->expr()->eq('r.deleted', ':false')
        ->setMaxResults(50)
        ->setFirstResult($page * 50)
        ->orderBy('r.id', 'asc')
        ->setParameters(new ArrayCollection([
            new Parameter('env', $env),
        ]));

        return new Paginator($qb->getQuery());
    }

    public function findOneById(int $id): Revision
    {
        $qb = $this->createQueryBuilder('r')
            ->where('r.id = :id')
            ->setParameter('id', $id);

        return $qb->getQuery()->getSingleResult();
    }

    public function hashReferenced(string $hash): int
    {
        $connection = $this->getEntityManager()->getConnection();

        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            $result = $this->getEntityManager()->getConnection()->fetchAllAssociative(\sprintf("select count(*) as counter FROM public.revision where raw_data::text like '%%%s%%'", $hash));

            return (int) $result[0]['counter'];
        }

        try {
            $qb = $this->createQueryBuilder('r')
                ->select('count(r)')
                ->where('r.rawData like :hash')
                ->setParameter('hash', \sprintf('%%%s%%', $hash));
            $query = $qb->getQuery();

            return (int) $query->getSingleScalarResult();
        } catch (NonUniqueResultException) {
            throw new \RuntimeException(\sprintf('Revision with hash "%s" has non unique results!', $hash));
        }
    }

    /**
     * @return Paginator<Revision>
     */
    public function getRevisionsPaginatorPerEnvironmentAndContentType(Environment $env, ContentType $contentType, int $page = 0, int $size = 50): Paginator
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->addSelect('er, e')
            ->join('r.environmentRevisions', 'er')
            ->join('er.environment', 'e')
            ->andWhere('er.environment = :env')
            ->andWhere('r.contentType = :ct')
            ->andWhere($qb->expr()->isNull('er.deleted'))
            ->setMaxResults($size)
            ->setFirstResult($page * $size)
            ->orderBy('r.id', 'asc')
            ->setParameters(new ArrayCollection([
                new Parameter('env', $env),
                new Parameter('ct', $contentType),
            ]));

        return new Paginator($qb->getQuery());
    }

    public function findByEnvironment(string $ouuid, ContentType $contentType, Environment $environment): Revision
    {
        $qb = $this->createQueryBuilder('r');
        $qb->join('r.environmentRevisions', 'er')
            ->andWhere('r.ouuid = :ouuid')
            ->andWhere('r.contentType = :contentType')
            ->andWhere('er.environment = :env')
            ->andWhere($qb->expr()->isNull('er.deleted'))
            ->setParameter('ouuid', $ouuid)
            ->setParameter('contentType', $contentType)
            ->setParameter('env', $environment);

        return $qb->getQuery()->getSingleResult();
    }

    /**
     * @param string[] $circles
     *
     * @return array<array{content_type_id: int, counter: int}>
     */
    public function draftCounterGroupedByContentType(array $circles, bool $isAdmin): array
    {
        $qb = $this->makeQueryBuilder(isDraft: true, isAdmin: $isAdmin, circles: $circles);
        $qb
            ->select('c.id content_type_id')
            ->addSelect('count(c.id) counter')
            ->groupBy('c.id');

        return $qb->getQuery()->getResult();
    }

    /**
     * @param string[] $contentTypes
     */
    public function countDifferencesBetweenEnvironment(int $source, int $target, array $contentTypes = []): int
    {
        $sqb = $this->getCompareQueryBuilder($source, $target, $contentTypes);
        $sqb->select('max(r.id)');

        $qb = $this->createQueryBuilder('rev');
        $qb->select('count(rev)');
        $qb->where($qb->expr()->in('rev.id', $sqb->getDQL()));
        $qb->setParameters(new ArrayCollection([
            new Parameter('false', false),
            new Parameter('source', $source),
            new Parameter('target', $target),
        ]));

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param string[] $contentTypes
     * @param string[] $ouuids
     */
    private function getCompareQueryBuilder(int $source, int $target, array $contentTypes, array $ouuids = [], string $searchValue = ''): QueryBuilder
    {
        $qb = $this->createQueryBuilder('r');
        $qb->select('c.id', 'c.color', 'c.name content_type_name', 'c.singularName content_type_singular_name', 'c.icon', 'r.ouuid', "CONCAT(c.name, ':', r.ouuid) AS emsLink", 'max(r.labelField) as item_labelField', 'count(c.id) counter', "min(concat(e.id, '/',r.id, '/', r.created, '/', r.finalizedBy)) minrevid", "max(concat(e.id, '/',r.id, '/', r.created, '/', r.finalizedBy)) maxrevid", 'max(r.id) lastRevId')
        ->join('r.contentType', 'c')
        ->join('r.environmentRevisions', 'er')
        ->join('er.environment', 'e')
        ->where('e.id in (:source, :target)')
        ->andWhere($qb->expr()->eq('r.deleted', ':false'))
        ->andWhere($qb->expr()->eq('c.deleted', ':false'))
        ->andWhere($qb->expr()->isNull('er.deleted'))
        ->groupBy('c.id', 'c.name', 'c.icon', 'r.ouuid', 'c.orderKey')
        ->orHaving('count(r.id) = 1')
        ->orHaving('max(r.id) <> min(r.id)')
        ->setParameters(new ArrayCollection([
            new Parameter('source', $source),
            new Parameter('target', $target),
            new Parameter('false', false),
        ]));

        if ([] !== $ouuids) {
            $qb->andWhere($qb->expr()->notIn('r.ouuid', $ouuids));
        }

        if ('' !== $searchValue) {
            $literal = $qb->expr()->literal('%'.\strtolower($searchValue).'%');
            $or = $qb->expr()->orX(
                $qb->expr()->like('LOWER(r.lockBy)', $literal),
                $qb->expr()->like('LOWER(r.autoSaveBy)', $literal),
                $qb->expr()->like('LOWER(r.labelField)', $literal),
            );
            $qb->andWhere($or);
        }

        if ([] !== $contentTypes) {
            $qb->andWhere("c.name in ('".\implode("','", $contentTypes)."')");
        }

        return $qb;
    }

    /**
     * @param string[] $contentTypes
     *
     * @return array<mixed>
     */
    public function compareEnvironment(int $source, int $target, array $contentTypes, int $from, int $limit, string $orderField = 'contenttype', string $orderDirection = 'ASC'): array
    {
        $orderField = match ($orderField) {
            'label' => 'item_labelField',
            default => 'c.name',
        };
        $qb = $this->getCompareQueryBuilder($source, $target, $contentTypes);
        $qb->addOrderBy($orderField, $orderDirection)
        ->addOrderBy('r.ouuid')
        ->setFirstResult($from)
        ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    public function countByContentType(ContentType $contentType): int
    {
        return (int) $this->createQueryBuilder('a')
        ->select('COUNT(a)')
        ->where('a.contentType = :contentType')
        ->setParameter('contentType', $contentType)
        ->getQuery()
        ->getSingleScalarResult();
    }

    public function countRevisions(string $ouuid, ContentType $contentType): int
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->select('COUNT(r.id)')
            ->andWhere($qb->expr()->eq('r.ouuid', ':ouuid'))
            ->andWhere($qb->expr()->eq('r.contentType', ':contentType'))
            ->setParameters(new ArrayCollection([
                new Parameter('ouuid', $ouuid),
                new Parameter('contentType', $contentType),
            ]));

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function revisionsLastPage(string $ouuid, ContentType $contentType): int
    {
        return (int) \floor($this->countRevisions($ouuid, $contentType) / 5.0) + 1;
    }

    public function firstElemOfPage(int $page): int
    {
        return ($page - 1) * 5;
    }

    /**
     * @return Revision[]
     */
    public function getAllRevisionsSummary(string $ouuid, ContentType $contentType, int $page = 1): array
    {
        $qb = $this->createQueryBuilder('r');
        $qb->select('r', 'er');
        $qb->leftJoin(
            'r.environmentRevisions',
            'er',
            'WITH',
            $qb->expr()->isNull('er.deleted')
        );
        $qb->where($qb->expr()->eq('r.ouuid', ':ouuid'));
        $qb->andWhere($qb->expr()->eq('r.contentType', ':contentType'));
        $qb->setMaxResults(5);
        $qb->setFirstResult(($page - 1) * 5);
        $qb->orderBy('r.created', \SortDirection::Descending);
        $qb->setParameter('ouuid', $ouuid);
        $qb->setParameter('contentType', $contentType);

        return $qb->getQuery()->getResult();
    }

    public function findByOuuidContentTypeAndEnvironment(Revision $revision, ?Environment $env = null): ?Revision
    {
        $env ??= $revision->giveContentType()->giveEnvironment();

        return $this->findByOuuidAndContentTypeAndEnvironment($revision->giveContentType(), $revision->giveOuuid(), $env);
    }

    public function findByOuuidAndContentTypeAndEnvironment(ContentType $contentType, string $ouuid, Environment $env): ?Revision
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->join('r.environmentRevisions', 'er')
            ->andWhere($qb->expr()->eq('r.ouuid', ':ouuid'))
            ->andWhere($qb->expr()->eq('er.environment', ':env'))
            ->andWhere($qb->expr()->eq('r.contentType', ':contentTypeId'))
            ->andWhere($qb->expr()->isNull('er.deleted'))
            ->setParameters(new ArrayCollection([
                new Parameter('ouuid', $ouuid),
                new Parameter('env', $env),
                new Parameter('contentTypeId', $contentType->getId()),
            ]));

        $result = $qb->getQuery()->getResult();

        if ((\is_countable($result) ? \count($result) : 0) > 1) {
            throw new NonUniqueResultException($ouuid.' is publish multiple times in '.$env->getName());
        }

        if (isset($result[0]) && $result[0] instanceof Revision) {
            return $result[0];
        }

        return null;
    }

    public function unlockRevision(int $revisionId): int
    {
        $qb = $this->createQueryBuilder('r')->update()
            ->set('r.lockBy', '?1')
            ->set('r.lockUntil', '?2')
            ->where('r.id = ?3')
            ->setParameter(1, null)
            ->setParameter(2, null)
            ->setParameter(3, $revisionId);

        return (int) $qb->getQuery()->execute();
    }

    public function finaliseRevision(ContentType $contentType, string $ouuid, \DateTimeImmutable $now, string $lockUser): int
    {
        $qb = $this->createQueryBuilder('r')->update()
            ->set('r.endTime', '?1')
            ->where('r.contentType = ?2')
            ->andWhere('r.ouuid = ?3')
            ->andWhere('r.endTime is null')
            ->andWhere('r.lockBy  <> ?4 OR r.lockBy is null')
            ->setParameter(1, $now, Types::DATETIME_IMMUTABLE)
            ->setParameter(2, $contentType)
            ->setParameter(3, $ouuid)
            ->setParameter(4, $lockUser);

        return (int) $qb->getQuery()->execute();
    }

    public function getCurrentRevision(ContentType $contentType, string $ouuid): ?Revision
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->andWhere($qb->expr()->eq('r.ouuid', ':ouuid'))
            ->andWhere($qb->expr()->eq('r.contentType', ':contentType'))
            ->andWhere($qb->expr()->isNull('r.endTime'))
            ->setParameters(new ArrayCollection([
                new Parameter('ouuid', $ouuid),
                new Parameter('contentType', $contentType),
            ]));

        $revision = $qb->getQuery()->getOneOrNullResult();

        return $revision instanceof Revision ? $revision : null;
    }

    public function publishRevision(Revision $revision, bool $draft = false): int
    {
        $qb = $this->createQueryBuilder('r')->update()
        ->set('r.draft', ':draft')
        ->set('r.lockBy', 'null')
        ->set('r.lockUntil', 'null')
        ->set('r.endTime', 'null')
        ->where('r.id = :id')
        ->setParameters(new ArrayCollection([
            new Parameter('draft', $draft),
            new Parameter('id', $revision->getId()),
        ]));

        return (int) $qb->getQuery()->execute();
    }

    public function deleteOldest(ContentType $contentType, ?string $ouuid): int
    {
        $conn = $this->getEntityManager()->getConnection();

        $qbSub = $conn->createQueryBuilder();
        $qbSub
            ->select('old.ouuid, min(old.start_time) as minStartTime')
            ->from('revision', 'old')
            ->join('old', 'environment_revision', 'er', 'er.revision_id = old.id')
            ->groupBy('old.ouuid');

        $qbSelect = $conn->createQueryBuilder();
        $qbSelect
            ->from('revision', 'r')
            ->innerJoin('r', \sprintf('(%s)', $qbSub->getSQL()), 'sub', 'sub.ouuid = r.ouuid')
            ->join('r', 'content_type', 'c', 'r.content_type_id = c.id')
            ->andWhere($qbSelect->expr()->lt('r.start_time', 'sub.minStartTime'))
            ->andWhere($qbSelect->expr()->eq('c.id', ':content_type_id'))
            ->setParameter('content_type_id', $contentType->getId());
        if (null !== $ouuid) {
            $qbSelect->andWhere($qbSelect->expr()->eq('r.ouuid', ':ouuid'))
                ->setParameter('ouuid', $ouuid);
        }

        return $this->deleteByQueryBuilder($qbSelect);
    }

    public function deleteByContentType(ContentType $contentType): int
    {
        $conn = $this->getEntityManager()->getConnection();
        $qb = $conn->createQueryBuilder();
        $qb
            ->from('revision', 'r')
            ->join('r', 'content_type', 'c', 'r.content_type_id = c.id')
            ->andWhere($qb->expr()->eq('c.id', ':content_type_id'))
            ->setParameter('content_type_id', $contentType->getId());

        return $this->deleteByQueryBuilder($qb);
    }

    /**
     * @param string[] $ouuids
     */
    public function deleteByOuuids(array $ouuids): int
    {
        $conn = $this->getEntityManager()->getConnection();
        $qb = $conn->createQueryBuilder();
        $qb
            ->from('revision', 'r')
            ->andWhere($qb->expr()->in('r.ouuid', ':ouuids'))
            ->setParameter('ouuids', $ouuids, ArrayParameterType::STRING);

        return $this->deleteByQueryBuilder($qb);
    }

    public function lockRevisions(?ContentType $contentType, \DateTimeInterface $until, string $by, bool $force = false, ?string $ouuid = null, bool $onlyCurrentRevision = true): int
    {
        $qbSelect = $this->createQueryBuilder('s');
        $qbSelect
            ->select('s.id')
            ->andWhere($qbSelect->expr()->eq('s.deleted', $qbSelect->expr()->literal(false)))
            ->andWhere($qbSelect->expr()->eq('s.draft', $qbSelect->expr()->literal(false)))
        ;
        if ($onlyCurrentRevision) {
            $qbSelect->andWhere($qbSelect->expr()->isNull('s.endTime'));
        }

        $qbUpdate = $this->createQueryBuilder('r');
        $qbUpdate
            ->update()
            ->set('r.lockBy', ':by')
            ->set('r.lockUntil', ':until')
            ->setParameters(new ArrayCollection([
                new Parameter('by', $by),
                new Parameter('until', $until),
            ]));

        if (null !== $contentType) {
            $qbSelect->andWhere($qbSelect->expr()->eq('s.contentType', ':content_type'));
            $qbUpdate->setParameter('content_type', $contentType);
        }

        if (!$force) {
            $qbSelect->andWhere($qbSelect->expr()->orX(
                $qbSelect->expr()->lt('s.lockUntil', ':now'),
                $qbSelect->expr()->isNull('s.lockUntil')
            ));
            $qbUpdate->setParameter('now', new \DateTime());
        }

        if (null !== $ouuid) {
            $qbSelect->andWhere($qbSelect->expr()->eq('s.ouuid', ':ouuid'));
            $qbUpdate->setParameter('ouuid', $ouuid);
        }

        $qbUpdate->andWhere($qbUpdate->expr()->in('r.id', $qbSelect->getDQL()));

        return (int) $qbUpdate->getQuery()->execute();
    }

    /**
     * @param int[] $ids
     */
    public function lockRevisionsById(array $ids, string $by, \DateTime $until): int
    {
        $qbUpdate = $this->createQueryBuilder('r');
        $qbUpdate
            ->update()
            ->set('r.lockBy', ':by')
            ->set('r.lockUntil', ':until')
            ->andWhere($qbUpdate->expr()->in('r.id', ':ids'))
            ->setParameters(new ArrayCollection([
                new Parameter('ids', $ids, ArrayParameterType::INTEGER),
                new Parameter('by', $by),
                new Parameter('until', $until),
            ]));

        return $qbUpdate->getQuery()->execute();
    }

    public function lockAllRevisions(\DateTime $until, string $by): int
    {
        return $this->lockRevisions(null, $until, $by, true);
    }

    public function unlockRevisions(?ContentType $contentType, string $by): int
    {
        $qbSelect = $this->createQueryBuilder('s');
        $qbSelect
            ->select('s.id')
            ->andWhere($qbSelect->expr()->eq('s.lockBy', ':by'))
            ->andWhere($qbSelect->expr()->eq('s.deleted', $qbSelect->expr()->literal(false)))
            ->andWhere($qbSelect->expr()->eq('s.draft', $qbSelect->expr()->literal(false)))
        ;

        $qbUpdate = $this->createQueryBuilder('u');
        $qbUpdate
            ->update()
            ->set('u.lockBy', ':null')
            ->set('u.lockUntil', ':null')
            ->setParameters(new ArrayCollection([
                new Parameter('by', $by),
                new Parameter('null', null),
            ]))
        ;

        if (null !== $contentType) {
            $qbSelect->andWhere($qbSelect->expr()->eq('s.contentType', ':content_type'));
            $qbUpdate->setParameter('content_type', $contentType);
        }

        $qbUpdate->andWhere($qbUpdate->expr()->in('u.id', $qbSelect->getDQL()));

        return $qbUpdate->getQuery()->execute();
    }

    /**
     * @param int[] $ids
     */
    public function unlockRevisionsById(array $ids): int
    {
        $qbUpdate = $this->createQueryBuilder('r');
        $qbUpdate
            ->update()
            ->set('r.lockBy', ':null')
            ->set('r.lockUntil', ':null')
            ->andWhere($qbUpdate->expr()->in('r.id', ':ids'))
            ->setParameters(new ArrayCollection([
                new Parameter('null', null),
                new Parameter('ids', $ids, ArrayParameterType::INTEGER),
            ]));

        return $qbUpdate->getQuery()->execute();
    }

    public function unlockAllRevisions(string $by): int
    {
        return $this->unlockRevisions(null, $by);
    }

    /**
     * @return Revision[]
     */
    public function findAllWithCurrentTask(?\DateTimeImmutable $deadlineStart = null, ?\DateTimeImmutable $deadlineEnd = null, TaskStatus ...$status): array
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->addSelect('r', 't')
            ->join('r.taskCurrent', 't')
            ->andWhere($qb->expr()->isNotNull('r.taskCurrent'))
            ->andWhere($qb->expr()->isNull('r.endTime'))
            ->andWhere($qb->expr()->eq('r.deleted', $qb->expr()->literal(false)))
            ->orderBy('t.deadline, t.status')
        ;

        if ($deadlineStart instanceof \DateTimeImmutable) {
            $qb
                ->andWhere($qb->expr()->gte('t.deadline', ':deadline_start'))
                ->setParameter('deadline_start', $deadlineStart->setTime(0, 0)->format(\DATE_ATOM));
        }

        if ($deadlineEnd instanceof \DateTimeImmutable) {
            $qb
                ->andWhere($qb->expr()->lte('t.deadline', ':deadline_end'))
                ->setParameter('deadline_end', $deadlineEnd->setTime(23, 59, 59)->format(\DATE_ATOM));
        }

        if ([] !== $status) {
            $statuses = \array_map(static fn (TaskStatus $s) => $s->value, $status);
            $qb
                ->andWhere($qb->expr()->in('t.status', ':status'))
                ->setParameter('status', $statuses, ArrayParameterType::STRING);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Paginator<Revision>
     */
    public function findAllLockedRevisions(ContentType $contentType, string $lockBy, int $page = 0, int $limit = 50): Paginator
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->andWhere($qb->expr()->eq('r.contentType', ':content_type'))
            ->andWhere($qb->expr()->eq('r.lockBy', ':username'))
            ->andWhere($qb->expr()->isNull('r.endTime'))
            ->setMaxResults($limit)
            ->setFirstResult($page * $limit)
            ->orderBy('r.id', 'asc')
            ->setParameters(new ArrayCollection([
                new Parameter('content_type', $contentType),
                new Parameter('username', $lockBy),
            ]))
        ;

        return new Paginator($qb->getQuery());
    }

    public function countLockedRevisions(ContentType $contentType, string $lockBy): int
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->select('count(r.id)')
            ->andWhere($qb->expr()->eq('r.contentType', ':content_type'))
            ->andWhere($qb->expr()->eq('r.lockBy', ':username'))
            ->andWhere($qb->expr()->isNull('r.endTime'))
            ->setParameters(new ArrayCollection([
                new Parameter('content_type', $contentType),
                new Parameter('username', $lockBy),
            ]))
        ;

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return array<string, Revision[]>
     */
    public function findAllCurrentRevisions(EMSLink ...$emsIds): array
    {
        $ouuids = \array_map(static fn (EMSLink $link) => $link->getOuuid(), $emsIds);

        $qb = $this->createQueryBuilder('r');
        $qb
            ->addSelect('c')
            ->addSelect('er')
            ->addSelect('e')
            ->join('r.contentType', 'c')
            ->leftJoin('r.environmentRevisions', 'er')
            ->leftJoin('er.environment', 'e')
            ->andWhere($qb->expr()->eq('c.active', $qb->expr()->literal(true)))
            ->andWhere($qb->expr()->eq('c.deleted', $qb->expr()->literal(false)))
            ->andWhere($qb->expr()->eq('r.deleted', $qb->expr()->literal(false)))
            ->andWhere($qb->expr()->isNull('er.deleted'))
            ->andWhere($qb->expr()->in('r.ouuid', ':ouuids'))
            ->andWhere($qb->expr()->orX(
                $qb->expr()->isNotNull('e.id'),
                $qb->expr()->eq('r.draft', $qb->expr()->literal(true))
            ))
            ->setParameter('ouuids', $ouuids, ArrayParameterType::STRING);

        /** @var Revision[] $revisions */
        $revisions = $qb->getQuery()->getResult();
        $publishedRevisions = [];

        foreach ($revisions as $revision) {
            $publishedRevisions[$revision->getEmsId()][] = $revision;
        }

        return $publishedRevisions;
    }

    /**
     * @return \Traversable<int, string>
     */
    public function findAllOuuidsByContentTypeAndEnvironment(ContentType $contentType, Environment $environment): \Traversable
    {
        $connection = $this->getEntityManager()->getConnection();

        $qb = $connection->createQueryBuilder();
        $qb->select('r.ouuid')
            ->from('revision', 'r')
            ->join('r', 'content_type', 'c', 'r.content_type_id = c.id')
            ->join('r', 'environment_revision', 'er', 'er.revision_id = r.id')
            ->andWhere($qb->expr()->eq('er.environment_id', ':environment_id'))
            ->andWhere($qb->expr()->eq('c.id', ':content_type_id'));

        return $connection->iterateColumn($qb->getSQL(), [
            'environment_id' => $environment->getId(),
            'content_type_id' => $contentType->getId(),
        ]);
    }

    /**
     * @param string[] $circles
     *
     * @return Revision[]
     */
    public function findAllDrafts(array $circles = []): array
    {
        $qb = $this->makeQueryBuilder(isDraft: true)->orderBy('r.id', 'asc');

        if ([] !== $circles) {
            $inCircles = $qb->expr()->orX();
            foreach ($circles as $counter => $circle) {
                $inCircles->add($qb->expr()->like('r.circles', ':circle'.$counter));
                $qb->setParameter('circle'.$counter, '%'.$circle.'%');
            }
            $qb->andWhere($inCircles);
        }

        return $qb->getQuery()->execute();
    }

    /**
     * @return Revision[]
     */
    public function findAllByContentTypeAndUuids(ContentType $contentType, string ...$uuids): array
    {
        $qb = $this->makeQueryBuilder(contentTypeName: $contentType->getName(), isDraft: null);

        return $qb
            ->andWhere($qb->expr()->in('r.ouuid', ':uuids'))
            ->setParameter('uuids', $uuids, ArrayParameterType::STRING)
            ->getQuery()
            ->execute();
    }

    /**
     * @return Revision[]
     */
    public function findTrashRevisions(ContentType $contentType, string ...$ouuids): array
    {
        $qb = $this->makeQueryBuilder(
            contentTypeName: $contentType->getName(),
            isCurrent: null,
            isDeleted: true
        );

        $qb
            ->andWhere($qb->expr()->in('r.ouuid', ':ouuids'))
            ->orderBy('r.startTime', \SortDirection::Descending)
            ->setParameter('ouuids', $ouuids, ArrayParameterType::STRING);

        return $qb->getQuery()->execute();
    }

    public function findLatestVersion(ContentType $contentType, string $versionOuuid, ?Environment $environment = null): ?Revision
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->andWhere($qb->expr()->eq('r.versionUuid', ':version_ouuid'))
            ->setParameter('version_ouuid', $versionOuuid);

        if ($environment instanceof Environment) {
            $qb
                ->join('r.environmentRevisions', 'er')
                ->andWhere($qb->expr()->eq('er.environment', ':environment'))
                ->andWhere($qb->expr()->isNull('er.deleted'))
                ->setParameter('environment', $environment);
        } else {
            $qb->andWhere($qb->expr()->isNull('r.endTime'));
        }

        /** @var Revision[] $revisions */
        $revisions = $qb->getQuery()->getResult();
        if (null === $toField = $contentType->getVersioning()->field(VersionFields::DATE_TO)) {
            return null;
        }

        foreach ($revisions as $revision) {
            $toFieldValue = $revision->getRawData()[$toField] ?? 'latest';
            if ('latest' === $toFieldValue) {
                return $revision;
            }
        }

        return null;
    }

    public function findPreviousRevision(Revision $revision): ?Revision
    {
        return $this->findOneBy([
            'ouuid' => $revision->getOuuid(),
            'endTime' => $revision->getStartTime(),
            'draft' => false,
        ]);
    }

    /**
     * @param string[] $contentTypes
     *
     * @return Revision[]
     */
    public function getAvailableRevisionsForRelease(int $from, int $size, Release $release, array $contentTypes, ?string $orderField, \SortDirection $orderDirection, string $searchValue): array
    {
        $qb = $this->getCompareQueryBuilder($release->getEnvironmentSource()->getId(), $release->getEnvironmentTarget()->getId(), $contentTypes, $release->getRevisionsOuuids(), $searchValue);
        if ($orderField) {
            $qb->orderBy('r.'.$orderField, $orderDirection);
        } else {
            $qb->orderBy('r.ouuid', $orderDirection);
        }
        $qb->setFirstResult($from)
            ->setMaxResults($size);

        return $qb->getQuery()->execute();
    }

    /**
     * @param string[] $contentTypes
     */
    public function countAvailableRevisionsForRelease(Release $release, array $contentTypes, string $searchValue): int
    {
        $sqb = $this->getCompareQueryBuilder($release->getEnvironmentSource()->getId(), $release->getEnvironmentTarget()->getId(), $contentTypes, $release->getRevisionsOuuids(), $searchValue);
        $sqb->select('max(r.id)');

        $qb = $this->createQueryBuilder('rev');
        $qb->select('count(rev)');
        $qb->where($qb->expr()->in('rev.id', $sqb->getDQL()));
        $qb->setParameters(new ArrayCollection([
            new Parameter('source', $release->getEnvironmentSource()->getId()),
            new Parameter('target', $release->getEnvironmentTarget()->getId()),
            new Parameter('false', false),
        ]));
        $query = $qb->getQuery();

        return (int) $query->getSingleScalarResult();
    }

    /**
     * @return Revision[]
     */
    public function findAllByVersionUuid(UuidInterface $versionUuid, Environment $defaultEnvironment): array
    {
        $qb = $this->createQueryBuilder('r');
        $qb
            ->addSelect('er_all')
            ->join('r.contentType', 'c')
            ->leftJoin('r.environmentRevisions', 'er_all', Join::WITH, $qb->expr()->isNull('er_all.deleted'))
            ->join(
                'r.environmentRevisions',
                'er_env',
                Join::WITH,
                $qb->expr()->andX(
                    $qb->expr()->eq('er_env.environment', ':environment'),
                    $qb->expr()->isNull('er_env.deleted')
                )
            )
            ->andWhere($qb->expr()->eq('r.versionUuid', ':version_uuid'))
            ->andWhere($qb->expr()->eq('c.deleted', $qb->expr()->literal(false)))
            ->andWhere($qb->expr()->eq('c.active', $qb->expr()->literal(true)))
            ->andWhere($qb->expr()->eq('r.deleted', $qb->expr()->literal(false)))
            ->setParameters(new ArrayCollection([
                new Parameter('version_uuid', $versionUuid),
                new Parameter('environment', $defaultEnvironment),
            ]));

        return $qb->getQuery()->execute();
    }

    private function deleteByQueryBuilder(DBALQueryBuilder $queryBuilder): int
    {
        $conn = $this->getEntityManager()->getConnection();
        $revisionIds = $queryBuilder->select('r.id')->getSQL();
        $revisionOuuids = $queryBuilder->select('r.ouuid')->getSQL();

        $qbDeleteNotifications = $conn->createQueryBuilder();
        $qbDeleteNotifications
            ->delete('notification')
            ->andWhere($qbDeleteNotifications->expr()->in('revision_id', $revisionIds));
        $this->copyParameters($qbDeleteNotifications, $queryBuilder);

        $qbDeleteNotifications->executeStatement();

        $qbUpdateRevisions = $conn->createQueryBuilder();
        $qbUpdateRevisions
            ->update('revision')
            ->set('task_current_id', 'null')
            ->set('task_planned_ids', 'null')
            ->set('task_approved_ids', 'null')
            ->andWhere($qbUpdateRevisions->expr()->in('id', $revisionIds));
        $this->copyParameters($qbUpdateRevisions, $queryBuilder);

        $qbUpdateRevisions->executeStatement();

        $qbDeleteTasks = $conn->createQueryBuilder();
        $qbDeleteTasks
            ->delete('task')
            ->andWhere($qbDeleteTasks->expr()->in('revision_ouuid', $revisionOuuids));
        $this->copyParameters($qbDeleteTasks, $queryBuilder);
        $qbDeleteTasks->executeStatement();

        $qbDelete = $conn->createQueryBuilder();
        $qbDelete
            ->delete('revision')
            ->andWhere($qbDelete->expr()->in('id', $revisionIds));
        $this->copyParameters($qbDelete, $queryBuilder);

        return (int) $qbDelete->executeStatement();
    }

    public function switchEnvironments(ContentType $contentType, Environment $target, string $username, int $batchSize = 500): void
    {
        $this->lockRevisions($contentType, new \DateTime('+60 min'), $username, true, null, false);
        $qb = $this->createQueryBuilder('r');
        $qb->join('r.environmentRevisions', 'er')
            ->join('er.environment', 'e')
            ->where('r.contentType = :ct')
            ->andWhere('e.id IN (:ids)')
            ->andWhere($qb->expr()->isNull('er.deleted'))
            ->setParameter('ids', [$contentType->giveEnvironment()->getId(), $target->getId()], ArrayParameterType::INTEGER)
            ->setParameter('ct', $contentType);
        $detachableEntities = [];
        foreach ($qb->getQuery()->execute() as $revision) {
            if (!$revision instanceof Revision) {
                throw new \RuntimeException('Unexpected object');
            }
            if ($revision->getEnvironments()->contains($contentType->giveEnvironment()) && $revision->getEnvironments()->contains($target)) {
                continue;
            }
            if ($revision->getEnvironments()->contains($contentType->giveEnvironment())) {
                $revision->addEnvironment($target, $username);
                $revision->removeEnvironment($contentType->giveEnvironment(), $username);
            } else {
                $revision->addEnvironment($contentType->giveEnvironment(), $username);
                $revision->removeEnvironment($target, $username);
            }
            $detachableEntities[] = $revision;
            if ((\count($detachableEntities) % $batchSize) === 0) {
                $this->getEntityManager()->flush();
                foreach ($detachableEntities as $detachableEntity) {
                    $this->getEntityManager()->detach($detachableEntity);
                }
                $detachableEntities = [];
            }
        }
        $this->getEntityManager()->flush();
        foreach ($detachableEntities as $detachableEntity) {
            $this->getEntityManager()->detach($detachableEntity);
        }
        $this->unlockRevisions($contentType, $username);
    }

    private function copyParameters(DBALQueryBuilder $target, DBALQueryBuilder $source): void
    {
        foreach ($source->getParameters() as $key => $value) {
            $target->setParameter($key, $value, $source->getParameterType($key));
        }
    }

    /**
     * @param string[] $circles
     */
    public function makeQueryBuilder(
        ?string $contentTypeName = null,
        ?bool $isCurrent = true,
        ?bool $isDeleted = false,
        ?bool $isDraft = false,
        ?bool $isAdmin = null,
        array $circles = [],
        string $searchValue = '',
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('r');
        $qb->join('r.contentType', 'c');

        if ($contentTypeName) {
            $qb
                ->andWhere($qb->expr()->eq('c.name', ':content_type_name'))
                ->setParameter('content_type_name', $contentTypeName);
        }

        if ($isCurrent) {
            $qb->andWhere($qb->expr()->isNull('r.endTime'));
        }
        if (null !== $isDeleted) {
            $qb->andWhere($qb->expr()->eq('r.deleted', $qb->expr()->literal($isDeleted)));
        }
        if (null !== $isDraft) {
            $qb->andWhere($qb->expr()->eq('r.draft', $qb->expr()->literal($isDraft)));
        }

        if (false === $isAdmin) {
            $inCircles = $qb->expr()->orX();
            $inCircles->add($qb->expr()->isNull('r.circles'));
            foreach ($circles as $counter => $circle) {
                $inCircles->add($qb->expr()->like('r.circles', ':circle'.$counter));
                $qb->setParameter('circle'.$counter, '%'.$circle.'%');
            }
            $qb->andWhere($inCircles);
        }

        if ('' !== $searchValue) {
            $qb
                ->andWhere($qb->expr()->orX(
                    $qb->expr()->like('LOWER(r.lockBy)', ':term'),
                    $qb->expr()->like('LOWER(r.autoSaveBy)', ':term'),
                    $qb->expr()->like('LOWER(r.labelField)', ':term'),
                ))
                ->setParameter(':term', '%'.\strtolower($searchValue).'%');
        }

        return $qb;
    }
}
