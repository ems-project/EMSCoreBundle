<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use EMS\CoreBundle\Entity\Job;

/**
 * @extends ServiceEntityRepository<Job>
 *
 * @method Job|null find($id, $lockMode = null, $lockVersion = null)
 * @method Job|null findOneBy(mixed[] $criteria, mixed[] $orderBy = null)
 * @method Job[]    findBy(mixed[] $criteria, mixed[] $orderBy = null, $limit = null, $offset = null)
 */
class JobRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Job::class);
    }

    public function findById(int $jobId): Job
    {
        if (null === $job = $this->findOneBy(['id' => $jobId])) {
            throw new \RuntimeException('Job not found');
        }

        return $job;
    }

    public function countJobs(string $searchValue = ''): int
    {
        $qb = $this->createQueryBuilder('job');
        $this->addSearchFilters($qb, $searchValue);

        return (int)
            $qb->select('COUNT(job)')
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }

    public function countPendingJobs(): int
    {
        $qb = $this->createQueryBuilder('job')->select('COUNT(job)');
        $qb->where($qb->expr()->eq('job.done', ':false'));
        $qb->setParameters(new ArrayCollection([new Parameter('false', false)]));

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function countFailedJobs(): int
    {
        $qb = $this->createQueryBuilder('job')->select('COUNT(job)');
        $qb->where($qb->expr()->eq('emsco_job_status', ':failed'));
        $qb->setParameter('failed', 'failed');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function countInProgress(?string $tag): int
    {
        $qb = $this->createQueryBuilder('job')->select('COUNT(job)');
        $qb->orWhere($qb->expr()->eq('job.started', $qb->expr()->literal(true)));
        $qb->orWhere($qb->expr()->isNotNull('job.runnerId'));
        $qb->andWhere($qb->expr()->eq('job.done', $qb->expr()->literal(false)));
        if (null !== $tag) {
            $qb->andWhere($qb->expr()->eq('job.tag', ':tag'));
            $qb->setParameter('tag', $tag);
        } else {
            $qb->andWhere($qb->expr()->isNull('job.tag'));
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return Job[]
     */
    public function getByIds(string ...$ids): array
    {
        $qb = $this->createQueryBuilder('j');
        $qb
            ->andWhere($qb->expr()->in('j.id', ':ids'))
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER);

        return $qb->getQuery()->getResult();
    }

    public function save(Job $job): void
    {
        $this->getEntityManager()->persist($job);
        $this->getEntityManager()->flush();
    }

    public function delete(Job $job): void
    {
        $this->getEntityManager()->remove($job);
        $this->getEntityManager()->flush();
    }

    public function clean(bool $skipFailed = true, ?\DateTimeInterface $modifiedBefore = null): int
    {
        $qb = $this->createQueryBuilder('job')->delete();
        $qb->andWhere($qb->expr()->eq('job.done', $qb->expr()->literal(true)));

        if ($skipFailed) {
            $qb->andWhere($qb->expr()->neq('job.status', $qb->expr()->literal('failed')));
        }

        if ($modifiedBefore) {
            $qb
                ->andWhere($qb->expr()->lt('field.date_modified', ':modified_before'))
                ->setParameter('modified_before', $modifiedBefore);
        }

        return (int) $qb->getQuery()->execute();
    }

    /**
     * @return Job[]
     */
    public function get(int $from, int $size, ?string $orderField, string $orderDirection, string $searchValue): array
    {
        $qb = $this->createQueryBuilder('job')
            ->setFirstResult($from)
            ->setMaxResults($size);
        $this->addSearchFilters($qb, $searchValue);

        if (\in_array($orderField, ['username', 'command', 'created', 'modified'], true)) {
            $qb->orderBy(\sprintf('job.%s', $orderField), $orderDirection);
        } else {
            $qb->orderBy('job.created', $orderDirection);
        }

        return $qb->getQuery()->execute();
    }

    /**
     * @return array<int, array{
     *     'tag'?: string,
     *     'last_created': string,
     *     'last_modified': string,
     *     'count_jobs': int,
     *     'count_jobs_pending': int,
     *     'count_jobs_started': int,
     *     'count_jobs_done': int,
     *     'count_jobs_failed': int
     * }>|list<array<string, mixed>>
     */
    public function summary(): array
    {
        $qb = $this->getEntityManager()->getConnection()->createQueryBuilder();
        $qb
            ->addSelect('tag')
            ->addSelect('max(created) as last_created')
            ->addSelect('max(modified) as last_modified')
            ->addSelect('count(id) as count_jobs')
            ->addSelect('count(CASE WHEN started = FALSE AND done = FALSE THEN 1 END) AS count_jobs_pending')
            ->addSelect('count(CASE WHEN started = TRUE AND done = FALSE THEN 1 END) AS count_jobs_started')
            ->addSelect("count(CASE WHEN done = TRUE and status != 'failed' THEN 1 END) AS count_jobs_done")
            ->addSelect("count(CASE WHEN status = 'failed' THEN 1 END) AS count_jobs_failed")
            ->from('job')
            ->groupBy('tag');

        return $qb->executeQuery()->fetchAllAssociative();
    }

    private function addSearchFilters(QueryBuilder $qb, string $searchValue): void
    {
        if ('' !== $searchValue) {
            $or = $qb->expr()->orX(
                $qb->expr()->like('job.username', ':term'),
                $qb->expr()->like('field.command', ':term'),
                $qb->expr()->like('key.job_output', ':term')
            );
            $qb->andWhere($or)
                ->setParameter(':term', '%'.$searchValue.'%');
        }
    }

    public function next(?string $tag): ?Job
    {
        $qb = $this->createQueryBuilder('job');
        $qb->andWhere($qb->expr()->eq('job.started', $qb->expr()->literal(false)));
        $qb->andWhere($qb->expr()->eq('job.done', $qb->expr()->literal(false)));
        $qb->andWhere($qb->expr()->isNull('job.runnerId'));
        if (null !== $tag) {
            $qb->andWhere($qb->expr()->eq('job.tag', ':tag'))
                ->setParameter('tag', $tag);
        } else {
            $qb->andWhere($qb->expr()->isNull('job.tag'));
        }
        $qb->orderBy('job.created', 'ASC');
        $qb->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * @return Job[]
     */
    public function getActiveDelegatedJobs(): array
    {
        $qb = $this->createQueryBuilder('job');
        $qb->andWhere($qb->expr()->eq('job.done', $qb->expr()->literal(false)));
        $qb->andWhere($qb->expr()->isNotNull('job.runnerId'));

        return $qb->getQuery()->execute();
    }
}
