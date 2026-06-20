<?php

namespace App\DTOs;

final readonly class ErpModulePageData
{
    /**
     * @param  list<array{label: string, value: int|float|string, icon: string, color: string}>  $cards
     * @param  list<string>  $filters
     * @param  list<string>  $headers
     * @param  list<array<string, int|float|string|null>>  $rows
     * @param  list<array{label: string, icon: string, style: string}>  $actions
     */
    public function __construct(
        public string $title,
        public string $subtitle,
        public string $module,
        public array $cards,
        public array $filters,
        public array $headers,
        public array $rows,
        public array $actions,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toViewData(): array
    {
        return [
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'module' => $this->module,
            'cards' => $this->cards,
            'filters' => $this->filters,
            'headers' => $this->headers,
            'rows' => $this->rows,
            'actions' => $this->actions,
        ];
    }
}
