<?php

namespace Modules\AdminModule\Services\AiManager;

class FindingDraft
{
    /**
     * @param  list<string>  $steps
     */
    public function __construct(
        public string $ruleKey,
        public string $severity,
        public string $entityType,
        public string $entityId,
        public ?string $ownerUserId,
        public string $title,
        public string $problem,
        public array $steps,
        public string $visitUrl,
        public string $visitLabel = 'Visit page',
        public string $focusKey = '',
    ) {}

    public function fingerprint(): string
    {
        return $this->ruleKey.':'.$this->entityType.':'.$this->entityId;
    }
}
