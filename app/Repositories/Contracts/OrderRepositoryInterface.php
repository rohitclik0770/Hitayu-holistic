<?php

namespace App\Repositories\Contracts;

use App\DTOs\OrderFilterData;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

interface OrderRepositoryInterface
{
    /**
     * @return LengthAwarePaginator<int, Order>
     */
    public function paginated(OrderFilterData $filters): LengthAwarePaginator;

    /**
     * @return Collection<int, Order>
     */
    public function listing(OrderFilterData $filters): Collection;

    public function findForDetail(Order $order): Order;

    /**
     * @return Builder<Order>
     */
    public function query(OrderFilterData $filters): Builder;
}
