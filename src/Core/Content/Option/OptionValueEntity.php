<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Option;

use Lohndruckerei\Mensura\Core\Content\AccessoryRule\AccessoryRuleCollection;
use Lohndruckerei\Mensura\Core\Content\Feature\Aggregate\FeatureValue\FeatureValueCollection;
use Lohndruckerei\Mensura\Core\Content\Calculation\Aggregate\CalculationOptionValue\CalculationOptionValueCollection;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCustomFieldsTrait;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OptionValueEntity extends Entity
{
    use EntityCustomFieldsTrait;
    use EntityIdTrait;

    protected ?string $optionSetId = null;
    protected ?\Lohndruckerei\Mensura\Core\Content\OptionSet\OptionSetEntity $optionSet = null;

    protected string $optionGroupId;
    protected string $technicalName;
    protected ?string $code = null;
    protected ?int $position = null;
    protected ?int $widthAdd = null;
    protected ?int $heightAdd = null;
    protected ?float $widthFactor = null;
    protected ?float $heightFactor = null;
    protected ?int $deliveryDays = null;
    protected ?int $width = null;
    protected ?int $height = null;
    protected ?array $exclusions = null;
    protected ?array $supplierCodes = null;
    protected ?string $mediaId = null;
    protected ?string $name = null;
    protected ?string $description = null;

    protected ?OptionGroupEntity $optionGroup = null;
    protected ?MediaEntity $media = null;
    protected ?CalculationOptionValueCollection $calculationAssignments = null;
    protected $translations;
    protected ?array $availability = null;
    protected ?array $badges = null;
    protected ?FeatureValueCollection $featureValues = null;
    protected ?AccessoryRuleCollection $accessoryRules = null;

    public function getOptionGroupId(): string
    {
        return $this->optionGroupId;
    }

    public function getTechnicalName(): string
    {
        return $this->technicalName;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getWidthAdd(): int
    {
        return $this->widthAdd ?? 0;
    }

    public function getHeightAdd(): int
    {
        return $this->heightAdd ?? 0;
    }

    public function getDeliveryDays(): ?int
    {
        return $this->deliveryDays;
    }

    public function getExclusions(): array
    {
        return $this->exclusions ?? [];
    }

    public function getSupplierCodes(): array
    {
        return $this->supplierCodes ?? [];
    }

    public function getOptionGroup(): ?OptionGroupEntity
    {
        return $this->optionGroup;
    }

    public function setOptionGroupId(string $optionGroupId): void
    {
        $this->optionGroupId = $optionGroupId;
    }

    public function setTechnicalName(string $technicalName): void
    {
        $this->technicalName = $technicalName;
    }

    public function setCode(?string $code): void
    {
        $this->code = $code;
    }

    public function getPosition(): ?int
    {
        return $this->position;
    }

    public function setPosition(?int $position): void
    {
        $this->position = $position;
    }

    public function setWidthAdd(?int $widthAdd): void
    {
        $this->widthAdd = $widthAdd;
    }

    public function setHeightAdd(?int $heightAdd): void
    {
        $this->heightAdd = $heightAdd;
    }

    public function getWidthFactor(): ?float
    {
        return $this->widthFactor;
    }

    public function setWidthFactor(?float $widthFactor): void
    {
        $this->widthFactor = $widthFactor;
    }

    public function getHeightFactor(): ?float
    {
        return $this->heightFactor;
    }

    public function setHeightFactor(?float $heightFactor): void
    {
        $this->heightFactor = $heightFactor;
    }

    public function setDeliveryDays(?int $deliveryDays): void
    {
        $this->deliveryDays = $deliveryDays;
    }

    public function setExclusions(?array $exclusions): void
    {
        $this->exclusions = $exclusions;
    }

    public function setSupplierCodes(?array $supplierCodes): void
    {
        $this->supplierCodes = $supplierCodes;
    }

    public function getMediaId(): ?string
    {
        return $this->mediaId;
    }

    public function setMediaId(?string $mediaId): void
    {
        $this->mediaId = $mediaId;
    }

    public function setName(?string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function setOptionGroup(?OptionGroupEntity $optionGroup): void
    {
        $this->optionGroup = $optionGroup;
    }

    public function getMedia(): ?MediaEntity
    {
        return $this->media;
    }

    public function setMedia(?MediaEntity $media): void
    {
        $this->media = $media;
    }

    public function getCalculationAssignments(): ?CalculationOptionValueCollection
    {
        return $this->calculationAssignments;
    }

    public function setCalculationAssignments(CalculationOptionValueCollection $calculationAssignments): void
    {
        $this->calculationAssignments = $calculationAssignments;
    }

    public function getTranslations()
    {
        return $this->translations;
    }

    public function setTranslations(\Shopware\Core\Framework\DataAbstractionLayer\EntityCollection $translations): void
    {
        $this->translations = $translations;
    }

    public function getOptionSetId(): ?string
    {
        return $this->optionSetId;
    }

    public function setOptionSetId(?string $optionSetId): void
    {
        $this->optionSetId = $optionSetId;
    }

    public function getOptionSet(): ?\Lohndruckerei\Mensura\Core\Content\OptionSet\OptionSetEntity
    {
        return $this->optionSet;
    }

    public function setOptionSet(?\Lohndruckerei\Mensura\Core\Content\OptionSet\OptionSetEntity $optionSet): void
    {
        $this->optionSet = $optionSet;
    }

    public function getWidth(): ?int
    {
        return $this->width;
    }

    public function setWidth(?int $width): void
    {
        $this->width = $width;
    }

    public function getHeight(): ?int
    {
        return $this->height;
    }

    public function setHeight(?int $height): void
    {
        $this->height = $height;
    }

    public function getAvailability(): ?array
    {
        return $this->availability;
    }

    public function setAvailability(?array $availability): void
    {
        $this->availability = $availability;
    }

    public function getBadges(): ?array
    {
        return $this->badges;
    }

    public function setBadges(?array $badges): void
    {
        $this->badges = $badges;
    }

    public function getFeatureValues(): ?FeatureValueCollection
    {
        return $this->featureValues;
    }

    public function setFeatureValues(FeatureValueCollection $featureValues): void
    {
        $this->featureValues = $featureValues;
    }

    public function getAccessoryRules(): ?AccessoryRuleCollection
    {
        return $this->accessoryRules;
    }

    public function setAccessoryRules(AccessoryRuleCollection $accessoryRules): void
    {
        $this->accessoryRules = $accessoryRules;
    }

    // Modul Teilung (Migration1794190000Panelization)
    protected ?int $printMargin = null;
    protected ?string $panelMode = null;
    protected ?int $minDeliveryDays = null;

    public function getPrintMargin(): ?int
    {
        return $this->printMargin;
    }

    public function setPrintMargin(?int $printMargin): void
    {
        $this->printMargin = $printMargin;
    }

    public function getPanelMode(): ?string
    {
        return $this->panelMode;
    }

    public function setPanelMode(?string $panelMode): void
    {
        $this->panelMode = $panelMode;
    }

    public function getMinDeliveryDays(): ?int
    {
        return $this->minDeliveryDays;
    }

    public function setMinDeliveryDays(?int $minDeliveryDays): void
    {
        $this->minDeliveryDays = $minDeliveryDays;
    }

    // Versandklasse (Migration1794200200ShippingClass, INTEGRATION.md 1)
    protected ?string $shippingClass = null;

    public function getShippingClass(): ?string
    {
        return $this->shippingClass;
    }

    public function setShippingClass(?string $shippingClass): void
    {
        $this->shippingClass = $shippingClass;
    }

    // Bohrungen (Migration1794200600Holes): Bohrbild und feste Anzahl je Stück
    protected ?string $holePattern = null;
    protected ?int $holeCount = null;

    public function getHolePattern(): ?string
    {
        return $this->holePattern;
    }

    public function setHolePattern(?string $holePattern): void
    {
        $this->holePattern = $holePattern;
    }

    public function getHoleCount(): ?int
    {
        return $this->holeCount;
    }

    public function setHoleCount(?int $holeCount): void
    {
        $this->holeCount = $holeCount;
    }

    // Druckangaben (Migration1794200700PrintSpec, INTEGRATION.md 1 „print“)
    protected ?int $printSides = null;
    protected ?string $printWhite = null;
    protected ?string $printWhiteOrder = null;

    public function getPrintSides(): ?int
    {
        return $this->printSides;
    }

    public function setPrintSides(?int $printSides): void
    {
        $this->printSides = $printSides;
    }

    public function getPrintWhite(): ?string
    {
        return $this->printWhite;
    }

    public function setPrintWhite(?string $printWhite): void
    {
        $this->printWhite = $printWhite;
    }

    public function getPrintWhiteOrder(): ?string
    {
        return $this->printWhiteOrder;
    }

    public function setPrintWhiteOrder(?string $printWhiteOrder): void
    {
        $this->printWhiteOrder = $printWhiteOrder;
    }

    // Mindestformat (Migration1794201000MinFormat): {width, height} in mm, ein Maß null = nur das andere zählt
    protected ?array $minFormat = null;

    /** @return array{width?: int|null, height?: int|null}|null */
    public function getMinFormat(): ?array
    {
        return $this->minFormat;
    }

    /** @param array{width?: int|null, height?: int|null}|null $minFormat */
    public function setMinFormat(?array $minFormat): void
    {
        $this->minFormat = $minFormat;
    }

    // Farbfelder und freie Eingabe (Migration1794201100OptionInput)
    protected ?string $color = null;
    protected ?string $colorCode = null;
    protected ?array $input = null;
    protected ?string $inputLabel = null;
    protected ?string $inputPlaceholder = null;
    protected ?string $inputHelpText = null;

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): void
    {
        $this->color = $color;
    }

    public function getColorCode(): ?string
    {
        return $this->colorCode;
    }

    public function setColorCode(?string $colorCode): void
    {
        $this->colorCode = $colorCode;
    }

    /** @return array{required?: bool, maxLength?: int, pattern?: string|null}|null */
    public function getInput(): ?array
    {
        return $this->input;
    }

    /** @param array{required?: bool, maxLength?: int, pattern?: string|null}|null $input */
    public function setInput(?array $input): void
    {
        $this->input = $input;
    }

    public function getInputLabel(): ?string
    {
        return $this->inputLabel;
    }

    public function setInputLabel(?string $inputLabel): void
    {
        $this->inputLabel = $inputLabel;
    }

    public function getInputPlaceholder(): ?string
    {
        return $this->inputPlaceholder;
    }

    public function setInputPlaceholder(?string $inputPlaceholder): void
    {
        $this->inputPlaceholder = $inputPlaceholder;
    }

    public function getInputHelpText(): ?string
    {
        return $this->inputHelpText;
    }

    public function setInputHelpText(?string $inputHelpText): void
    {
        $this->inputHelpText = $inputHelpText;
    }
}
