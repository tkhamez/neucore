<?php

declare(strict_types=1);

namespace Neucore\Repository;

use Doctrine\ORM\EntityRepository;
use Neucore\Entity\PlayerLogins;
use Neucore\Repository\Traits\DateHelper;
use OpenApi\Spec as OAS;

/**
 * @method PlayerLogins|null find($id, $lockMode = null, $lockVersion = null)
 * @method PlayerLogins|null findOneBy(array<string, mixed> $criteria, ?array<string, mixed> $orderBy = null)
 * @method PlayerLogins[] findBy(array<string, mixed> $criteria, ?array<string, mixed> $orderBy = null, $limit = null, $offset = null)
 */
#[OAS\Components]
class PlayerLoginsRepository extends EntityRepository
{
    use DateHelper;

    /** @return array<string, int|string>[] */
    #[OAS\Schema(
        component: 'PlayerLoginStatistics',
        required: ['unique_logins', 'total_logins', 'year', 'month'],
        properties: [
            new OAS\Property(property: 'unique_logins', schema: new OAS\Schema(type: 'integer')),
            new OAS\Property(property: 'total_logins', schema: new OAS\Schema(type: 'integer')),
            new OAS\Property(property: 'year', schema: new OAS\Schema(type: 'integer')),
            new OAS\Property(property: 'month', schema: new OAS\Schema(type: 'integer')),
        ],
    )]
    public function monthlySummary(int $endDate, int $months): array
    {
        $startDate = strtotime(date('Y-m-d H:i:s', $endDate) . " -$months months") ?: time();
        $start = $this->getDateNumber($startDate);
        $end = $this->getDateNumber($endDate);

        $qb = $this->createQueryBuilder('pl');
        $qb->select([
            'COUNT(pl.player) AS unique_logins',
            'SUM(pl.count) AS total_logins',
            'pl.year',
            'pl.month',
        ])
            ->where($qb->expr()->gt('(pl.year * 100) + pl.month', ':start'))
            ->setParameter('start', $start)
            ->andWhere($qb->expr()->lte('(pl.year * 100) + pl.month', ':end'))
            ->setParameter('end', $end)
            ->groupBy('pl.year', 'pl.month')
            ->orderBy('pl.year', 'DESC')->addOrderBy('pl.month', 'DESC')
        ;

        return array_map(function (array $r) {
            $r['total_logins'] = (int) $r['total_logins']; // it's a string for some reason
            return $r;
        }, $qb->getQuery()->getResult());
    }
}
