<?php
/**
 * Registry of add-on field types.
 *
 * @package SmartAddOns\Core\Fields
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields;

use SmartAddOns\Core\Fields\Contracts\FieldTypeInterface;
use SmartAddOns\Core\Fields\Types\CheckboxFieldType;
use SmartAddOns\Core\Fields\Types\CheckboxGroupFieldType;
use SmartAddOns\Core\Fields\Types\CustomPriceFieldType;
use SmartAddOns\Core\Fields\Types\DateFieldType;
use SmartAddOns\Core\Fields\Types\DropdownFieldType;
use SmartAddOns\Core\Fields\Types\ImageSelectFieldType;
use SmartAddOns\Core\Fields\Types\RadioFieldType;
use SmartAddOns\Core\Fields\Types\TextareaFieldType;
use SmartAddOns\Core\Fields\Types\TextFieldType;

defined('ABSPATH') || exit;

class FieldTypeRegistry {

    /** @var array<string, FieldTypeInterface> */
    private array $types = [];

    public function register(FieldTypeInterface $type): void {
        $this->types[ $type->type() ] = $type;
    }

    public function has(string $type): bool {
        return isset($this->types[ $type ]);
    }

    public function get(string $type): ?FieldTypeInterface {
        return $this->types[ $type ] ?? null;
    }

    /**
     * @return array<string, FieldTypeInterface>
     */
    public function all(): array {
        return $this->types;
    }

    /**
     * @return list<string>
     */
    public function types(): array {
        return array_keys($this->types);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toAdminList(): array {
        $list = [];

        foreach ($this->types as $type) {
            $list[] = array_merge(
                ['type' => $type->type()],
                $type->adminSchema()
            );
        }

        return $list;
    }

    public static function createDefault(): self {
        $registry = new self();
        $registry->register(new CheckboxFieldType());
        $registry->register(new CheckboxGroupFieldType());
        $registry->register(new RadioFieldType());
        $registry->register(new ImageSelectFieldType());
        $registry->register(new DropdownFieldType());
        $registry->register(new TextFieldType());
        $registry->register(new TextareaFieldType());
        $registry->register(new DateFieldType());
        $registry->register(new CustomPriceFieldType());

        /**
         * Allow extensions to register custom field types.
         *
         * @param FieldTypeRegistry $registry
         */
        do_action('saue_register_field_types', $registry);

        return $registry;
    }
}
