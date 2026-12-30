<?php

namespace App\Models\Behaviors;

use App\Models\Relations\MorphManyResearch;

trait Researchable
{
    use MorphManyResearch;

    /**
     * The laboratory of the player makes the research faster.
     *
     * @var float
     */
    public $researchFactor = 1;

    /**
     * Get the research experience attribute.
     *
     * @return int
     */
    public function getResearchExperienceAttribute()
    {
        return $this->getAttributeFromArray($this->researchExperienceKey());
    }

    /**
     * Get the research cost attribute.
     *
     * @return int
     */
    public function getResearchCostAttribute()
    {
        return $this->getAttributeFromArray($this->researchCostKey());
    }

    /**
     * Get the research time attribute.
     *
     * @return int
     */
    public function getResearchTimeAttribute()
    {
        return round(
            $this->getAttributeFromArray($this->researchTimeKey()) * $this->researchFactor / config('app.speed')
        );
    }

    /**
     * Get the research experience key.
     *
     * @return string
     */
    protected function researchExperienceKey()
    {
        return 'research_experience';
    }

    /**
     * Get the research cost key.
     *
     * @return string
     */
    protected function researchCostKey()
    {
        return 'research_cost';
    }

    /**
     * Get the research time key.
     *
     * @return string
     */
    protected function researchTimeKey()
    {
        return 'research_time';
    }
}
