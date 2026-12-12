<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * Admin > Fields: the text boxes, dropdowns and tick boxes each kind of
 * record offers, on top of the built-in fields.
 *
 * Pages:
 *   /admin/fields                    the record types, in workflow order
 *   /admin/fields/{type}             one record type's fields
 *   /admin/fields/{type}/new         add a field
 *   /admin/fields/{type}/preview     try the form out (nothing is saved)
 *   /admin/field/{id}                edit a field (and move, retire, restore, delete)
 *   /admin/field/{id}/move           move a field up or down in the form (POST only)
 *   /admin/field/{id}/retire         retire a field (POST only)
 *   /admin/field/{id}/restore        bring a retired field back (POST only)
 *   /admin/field/{id}/delete         delete an unused field (POST only)
 *
 * The rules live in FieldDefinitionService.
 */
final class FieldAdminController extends Controller
{
    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $this->requireAdmin($request);

        return $this->render('admin/fields/index', [
            'recordTypes' => RecordType::cases(),
            'counts'      => $this->app->fieldRepository()->activeCountsByRecordType(),
        ], 'Fields');
    }

    /** @param array<string, string> $params */
    public function recordType(Request $request, array $params): Response
    {
        $this->requireAdmin($request);
        $type = self::recordTypeFrom($params);

        $lists = [];
        foreach ($this->app->optionListRepository()->allLists() as $list) {
            $lists[$list->id] = $list;
        }

        return $this->render('admin/fields/record-type', [
            'type'   => $type,
            'fields' => $this->app->fieldRepository()->forRecordType($type, false),
            'lists'  => $lists,
        ], $type->label() . ' fields');
    }

    /** @param array<string, string> $params */
    public function newForm(Request $request, array $params): Response
    {
        $this->requireAdmin($request);
        $type = self::recordTypeFrom($params);

        return $this->fieldForm($type, null, [
            'label' => '', 'help_text' => '', 'input_type' => '', 'option_list_id' => '',
            'depends_on_field_id' => '', 'section' => '', 'is_required' => false, 'is_public' => true,
        ]);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $type = self::recordTypeFrom($params);

        try {
            $field = $this->app->fieldDefinitionService()->create($admin, $type, self::fieldInput($request));
        } catch (ValidationException $error) {
            return $this->fieldForm($type, null, self::oldInput($request), $error->errors());
        }

        $this->flash()->success("Added the field \"{$field->label}\".");

        return $this->redirect('/admin/fields/' . $type->slug());
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $this->requireAdmin($request);
        $field = $this->existingField($params);

        return $this->fieldForm($field->recordType, $field, [
            'label'               => $field->label,
            'help_text'           => (string) $field->helpText,
            'input_type'          => $field->inputType->value,
            'option_list_id'      => (string) $field->optionListId,
            'depends_on_field_id' => (string) $field->dependsOnFieldId,
            'section'             => (string) $field->section,
            'is_required'         => $field->isRequired,
            'is_public'           => $field->isPublic,
        ]);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $field = $this->existingField($params);

        try {
            $field = $this->app->fieldDefinitionService()->update($admin, $field->id, self::fieldInput($request));
        } catch (ValidationException $error) {
            return $this->fieldForm($field->recordType, $field, self::oldInput($request), $error->errors());
        }

        $this->flash()->success("Saved the field \"{$field->label}\".");

        return $this->redirect('/admin/fields/' . $field->recordType->slug());
    }

    /** @param array<string, string> $params */
    public function move(Request $request, array $params): Response
    {
        $direction = $request->post('direction') === Reorder::UP ? Reorder::UP : Reorder::DOWN;

        return $this->fieldAction($request, $params, function (User $admin, FieldDefinition $field) use ($direction): ?string {
            $this->app->fieldDefinitionService()->move($admin, $field->id, $direction);

            return null; // the new order is message enough
        });
    }

    /** @param array<string, string> $params */
    public function retire(Request $request, array $params): Response
    {
        return $this->fieldAction($request, $params, function (User $admin, FieldDefinition $field): string {
            $this->app->fieldDefinitionService()->setActive($admin, $field->id, false);

            return "\"{$field->label}\" is retired: it no longer shows on forms, and values already entered are kept.";
        });
    }

    /** @param array<string, string> $params */
    public function restore(Request $request, array $params): Response
    {
        return $this->fieldAction($request, $params, function (User $admin, FieldDefinition $field): string {
            $this->app->fieldDefinitionService()->setActive($admin, $field->id, true);

            return "\"{$field->label}\" is back on the form.";
        });
    }

    /** @param array<string, string> $params */
    public function delete(Request $request, array $params): Response
    {
        return $this->fieldAction($request, $params, function (User $admin, FieldDefinition $field): string {
            $this->app->fieldDefinitionService()->delete($admin, $field->id);

            return "Deleted the field \"{$field->label}\".";
        });
    }

    /**
     * Try the form out: the custom fields exactly as growers will see them.
     *
     * @param array<string, string> $params
     */
    public function preview(Request $request, array $params): Response
    {
        $this->requireAdmin($request);

        return $this->previewPage(self::recordTypeFrom($params), [], [], null);
    }

    /**
     * Check what was typed into the preview form and show how it would be
     * stored and displayed. Nothing is saved.
     *
     * @param array<string, string> $params
     */
    public function checkPreview(Request $request, array $params): Response
    {
        $this->requireAdmin($request);
        $type = self::recordTypeFrom($params);
        $raw = $request->postValue('custom');
        $raw = is_array($raw) ? $raw : [];
        $service = $this->app->fieldValueService();

        try {
            $values = $service->readInput($type, $raw);
        } catch (ValidationException $error) {
            return $this->previewPage($type, $raw, $error->errors(), null, 422);
        }

        return $this->previewPage($type, $raw, [], $service->displayRows($type, $values, true));
    }

    // ---- Helpers ------------------------------------------------------------

    /**
     * Show the add/edit field form.
     *
     * @param array<string, mixed>  $old    values to show in the inputs
     * @param array<string, string> $errors
     */
    private function fieldForm(RecordType $type, ?FieldDefinition $field, array $old, array $errors = []): Response
    {
        $fields = $this->app->fieldRepository();
        $lists = $this->app->optionListRepository()->allLists();

        // Dropdown fields of this record type that another field could depend on.
        $parentCandidates = array_values(array_filter(
            $fields->forRecordType($type, false),
            static fn (FieldDefinition $f): bool => $f->inputType === InputType::Dropdown && $f->id !== $field?->id
        ));

        $sections = array_values(array_unique(array_filter(array_map(
            static fn (FieldDefinition $f): ?string => $f->section,
            $fields->forRecordType($type, false)
        ))));

        return $this->render('admin/fields/field-form', [
            'type'             => $type,
            'field'            => $field,
            'old'              => $old,
            'errors'           => $errors,
            'inputTypes'       => InputType::cases(),
            'lists'            => $lists,
            'parentCandidates' => $parentCandidates,
            'sections'         => $sections,
            'isLocked'         => $field !== null && $fields->valueCount($field->id) > 0,
        ], $field === null ? 'Add a field' : 'Edit field', $errors === [] ? 200 : 422);
    }

    /**
     * @param array<string, mixed>                                                      $raw
     * @param array<string, string>                                                     $errors
     * @param list<array{section: ?string, label: string, value: string, is_public: bool}>|null $result
     */
    private function previewPage(RecordType $type, array $raw, array $errors, ?array $result, int $status = 200): Response
    {
        $service = $this->app->fieldValueService();
        $fields = $service->formFields($type);

        return $this->render('admin/fields/preview', [
            'type'    => $type,
            'fields'  => $fields,
            'options' => $service->formOptions($fields),
            'input'   => $raw,
            'errors'  => $errors,
            'result'  => $result,
        ], $type->label() . ' form preview', $status);
    }

    /**
     * Run a one-click action on a field, show its message (or problem) and go
     * back to the field list.
     *
     * @param array<string, string>                                   $params
     * @param callable(User, FieldDefinition): ?string                $action returns the success message
     */
    private function fieldAction(Request $request, array $params, callable $action): Response
    {
        $admin = $this->requireAdmin($request);
        $field = $this->existingField($params);

        try {
            $message = $action($admin, $field);
            if ($message !== null) {
                $this->flash()->success($message);
            }
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect('/admin/fields/' . $field->recordType->slug());
    }

    /**
     * The submitted field form, in the shape FieldDefinitionService expects.
     *
     * @return array{label: string, help_text: string, input_type: string, option_list_id: ?int,
     *               depends_on_field_id: ?int, section: string, is_required: bool, is_public: bool}
     */
    private static function fieldInput(Request $request): array
    {
        return [
            'label'               => $request->post('label'),
            'help_text'           => $request->post('help_text'),
            'input_type'          => $request->post('input_type'),
            'option_list_id'      => self::optionalId($request->post('option_list_id')),
            'depends_on_field_id' => self::optionalId($request->post('depends_on_field_id')),
            'section'             => $request->post('section'),
            'is_required'         => $request->checked('is_required'),
            'is_public'           => $request->checked('is_public'),
        ];
    }

    /** @return array<string, mixed> the submitted form, to show again after a problem */
    private static function oldInput(Request $request): array
    {
        $input = self::fieldInput($request);
        $input['option_list_id'] = (string) $input['option_list_id'];
        $input['depends_on_field_id'] = (string) $input['depends_on_field_id'];

        return $input;
    }

    private static function optionalId(string $value): ?int
    {
        return ctype_digit($value) ? (int) $value : null;
    }

    /** @param array<string, string> $params */
    private static function recordTypeFrom(array $params): RecordType
    {
        return RecordType::fromSlug($params['type'] ?? '') ?? throw HttpException::notFound('There is no such kind of record.');
    }

    /** @param array<string, string> $params */
    private function existingField(array $params): FieldDefinition
    {
        $id = $params['id'] ?? '';
        $field = ctype_digit($id) ? $this->app->fieldRepository()->find((int) $id) : null;

        return $field ?? throw HttpException::notFound('That field does not exist.');
    }
}
