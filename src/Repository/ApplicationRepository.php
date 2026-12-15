<?php

namespace App\Repository;

use App\Entity\Application;
use App\Entity\CandidateProfile;
use App\Entity\CompanyProfile;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Application>
 */
class ApplicationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Application::class);
    }

    /**
     * Applications submitted to the job offers of a company.
     *
     * @return Application[]
     */
    public function findByCompany(CompanyProfile $company): array
    {
        return $this->createQueryBuilder('a')
            ->join('a.jobOffer', 'j')
            ->where('j.company = :company')
            ->setParameter('company', $company)
            ->orderBy('a.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Whether the candidate applied to at least one job offer of the company.
     */
    public function hasCandidateAppliedToCompany(CandidateProfile $candidate, CompanyProfile $company): bool
    {
        return null !== $this->createQueryBuilder('a')
            ->select('a.id')
            ->join('a.jobOffer', 'j')
            ->where('a.candidate = :candidate')
            ->andWhere('j.company = :company')
            ->setParameter('candidate', $candidate)
            ->setParameter('company', $company)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    //    /**
    //     * @return Application[] Returns an array of Application objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('a')
    //            ->andWhere('a.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('a.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Application
    //    {
    //        return $this->createQueryBuilder('a')
    //            ->andWhere('a.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
