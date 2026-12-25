<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;

/**
 * Admin > Dropdown lists > Other names (D228): what others call the site's
 * species, varieties and hybrids, and who says so. Admins only.
 *
 *   /admin/classification-names                every name, and a form to add one (GET, POST)
 *   /admin/classification-names/{id}           change one (GET, POST)
 *   /admin/classification-names/{id}/remove    remove one (POST)
 *
 * The rules live in ClassificationNameService.
 */
final class ClassificationNameAdminController extends Controller
{
    private const PATH = '/admin/classification-names';

    private const EMPTY_FORM = ['name' => '', 'item' => '', 'with' => '', 'source' => '', 'note' => ''];

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $this->requireAdmin($request);

        return $this->indexPage(self::EMPTY_FORM, []);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $input = self::input($request);

        try {
            $this->app->classificationNameService()->add($admin, $input);
        } catch (ValidationException $error) {
            return $this->indexPage($input, $error->errors());
        }
        $this->flash()->success('Added the name.');

        return $this->redirect(self::PATH);
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $this->requireAdmin($request);
        $name = $this->nameFrom($params);

        return $this->editPage($name, ClassificationNameService::toFormInput($name), []);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $name = $this->nameFrom($params);
        $input = self::input($request);

        try {
            $changed = $this->app->classificationNameService()->update($admin, $name->id, $input);
        } catch (ValidationException $error) {
            return $this->editPage($name, $input, $error->errors());
        }
        $this->flash()->success($changed ? 'Saved the name.' : 'No changes to save.');

        return $this->redirect(self::PATH);
    }

    /** @param array<string, string> $params */
    public function remove(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $name = $this->nameFrom($params);
        $this->app->classificationNameService()->remove($admin, $name->id);
        $this->flash()->success("Removed {$name->name} ({$name->shortSource()}). The change log keeps what it said.");

        return $this->redirect(self::PATH);
    }

    // ---- Helpers --------------------------------------------------------

    /**
     * @param array<string, string> $old
     * @param array<string, string> $errors
     */
    private function indexPage(array $old, array $errors): Response
    {
        $service = $this->app->classificationNameService();

        return $this->render('admin/classification-names/index', [
            'names'   => $service->all()->names,
            'choices' => $service->choices(),
            'old'     => $old,
            'errors'  => $errors,
        ], 'Other names of species and hybrids', $errors === [] ? 200 : 422);
    }

    /**
     * @param array<string, string> $old
     * @param array<string, string> $errors
     */
    private function editPage(ClassificationName $name, array $old, array $errors): Response
    {
        return $this->render('admin/classification-names/edit', [
            'name'    => $name,
            'choices' => $this->app->classificationNameService()->choices(),
            'old'     => $old,
            'errors'  => $errors,
        ], 'Change ' . $name->name, $errors === [] ? 200 : 422);
    }

    /** @return array<string, string> */
    private static function input(Request $request): array
    {
        $input = [];
        foreach (array_keys(self::EMPTY_FORM) as $field) {
            $input[$field] = $request->post($field);
        }

        return $input;
    }

    /** @param array<string, string> $params */
    private function nameFrom(array $params): ClassificationName
    {
        $id = $params['id'] ?? '';
        if (!ctype_digit($id)) {
            throw HttpException::notFound('That name is not on record.');
        }

        return $this->app->classificationNameService()->find((int) $id);
    }
}
