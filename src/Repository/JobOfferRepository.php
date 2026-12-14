<?php

namespace App\Repository;

use App\Entity\CompanyProfile;
use App\Entity\JobOffer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<JobOffer>
 */
class JobOfferRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, JobOffer::class);
    }

    /**
     * Approved offers, plus every offer of $company (whatever its status) when given.
     *
     * @return JobOffer[]
     */
    public function findVisible(?CompanyProfile $company = null): array
    {
        $qb = $this->createQueryBuilder('j')
            ->where('j.status = :approved')
            ->setParameter('approved', JobOffer::STATUS_APPROVED)
            ->orderBy('j.id', 'ASC');

        if ($company) {
            $qb->orWhere('j.company = :company')->setParameter('company', $company);
        }

        return $qb->getQuery()->getResult();
    }

    //    /**
    //     * @return JobOffer[] Returns an array of JobOffer objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('j')
    //            ->andWhere('j.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('j.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?JobOffer
    //    {
    //        return $this->createQueryBuilder('j')
    //            ->andWhere('j.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
