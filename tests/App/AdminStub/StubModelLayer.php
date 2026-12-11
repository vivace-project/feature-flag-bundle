<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\AdminStub;

use Symfony\Component\Form\FormBuilderInterface;
use Vivace\AdminBundle\Admin\AdminInterface;
use Vivace\AdminBundle\Builder\DatagridBuilderInterface;
use Vivace\AdminBundle\Builder\FormContractorInterface;
use Vivace\AdminBundle\Builder\ListBuilderInterface;
use Vivace\AdminBundle\Builder\ShowBuilderInterface;
use Vivace\AdminBundle\Datagrid\DatagridInterface;
use Vivace\AdminBundle\Datagrid\ProxyQueryInterface;
use Vivace\AdminBundle\Exporter\DataSourceInterface;
use Vivace\AdminBundle\FieldDescription\FieldDescriptionCollection;
use Vivace\AdminBundle\FieldDescription\FieldDescriptionInterface;
use Vivace\AdminBundle\Model\ModelManagerInterface;

/**
 * The persistence layer the admin needs per manager type (with StubFieldDescriptionFactory), without a database: the tests check menus, access and routes
 * of the admins, never their data. Every call is an error, so a test that reaches it notices.
 *
 * @implements ModelManagerInterface<object>
 * @implements DatagridBuilderInterface<ProxyQueryInterface>
 */
final class StubModelLayer implements ModelManagerInterface, DataSourceInterface, FormContractorInterface, ShowBuilderInterface, ListBuilderInterface, DatagridBuilderInterface
{
    public const REACHED = 'The stub model layer of the tests was reached.';

    public function create(object $object): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function update(object $object): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function delete(object $object): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function findBy(string $class, array $criteria = []): array
    {
        throw new \LogicException(self::REACHED);
    }

    public function findOneBy(string $class, array $criteria = []): ?object
    {
        throw new \LogicException(self::REACHED);
    }

    public function find(string $class, $id): ?object
    {
        throw new \LogicException(self::REACHED);
    }

    public function batchDelete(string $class, ProxyQueryInterface $query): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function createQuery(string $class): ProxyQueryInterface
    {
        throw new \LogicException(self::REACHED);
    }

    public function getIdentifierValues(object $model): array
    {
        throw new \LogicException(self::REACHED);
    }

    public function getIdentifierFieldNames(string $class): array
    {
        throw new \LogicException(self::REACHED);
    }

    public function getNormalizedIdentifier(object $model): ?string
    {
        throw new \LogicException(self::REACHED);
    }

    public function getUrlSafeIdentifier(object $model): ?string
    {
        throw new \LogicException(self::REACHED);
    }

    public function reverseTransform(object $object, array $array = []): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function supportsQuery(object $query): bool
    {
        throw new \LogicException(self::REACHED);
    }

    public function executeQuery(object $query): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function getExportFields(string $class): array
    {
        throw new \LogicException(self::REACHED);
    }

    public function addIdentifiersToQuery(string $class, ProxyQueryInterface $query, array $idx): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function createIterator(ProxyQueryInterface $query, array $fields): \Iterator
    {
        throw new \LogicException(self::REACHED);
    }

    public function fixFieldDescription(FieldDescriptionInterface $fieldDescription): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function getFormBuilder(string $name, array $formOptions = []): FormBuilderInterface
    {
        throw new \LogicException(self::REACHED);
    }

    public function getDefaultOptions(?string $type, FieldDescriptionInterface $fieldDescription, array $formOptions = []): array
    {
        throw new \LogicException(self::REACHED);
    }

    public function getBaseList(array $options = []): FieldDescriptionCollection
    {
        throw new \LogicException(self::REACHED);
    }

    public function addField(FieldDescriptionCollection $list, ?string $type, FieldDescriptionInterface $fieldDescription): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function buildField(?string $type, FieldDescriptionInterface $fieldDescription): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function addFilter(DatagridInterface $datagrid, ?string $type, FieldDescriptionInterface $fieldDescription): void
    {
        throw new \LogicException(self::REACHED);
    }

    public function getBaseDatagrid(AdminInterface $admin, array $values = []): DatagridInterface
    {
        throw new \LogicException(self::REACHED);
    }
}
