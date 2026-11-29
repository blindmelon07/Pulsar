import { useForm } from '@inertiajs/react';
import { Pencil, Plus, Search, Tags } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { destroy, index, store, update } from '@/routes/categories';
import type { Paginated } from '@/types';

type Category = {
    id: number;
    name: string;
    description: string | null;
    products_count: number;
};

function CategoryDialog({
    category,
    open,
    onClose,
}: {
    category: Category | null;
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: category?.name ?? '',
        description: category?.description ?? '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (category) {
            put(update.url(category.id), options);
        } else {
            post(store.url(), options);
        }
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={category ? 'Edit category' : 'New category'}
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field label="Name" htmlFor="name" error={errors.name} required>
                    <Input
                        id="name"
                        autoFocus
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                </Field>
                <Field
                    label="Description"
                    htmlFor="description"
                    error={errors.description}
                >
                    <Input
                        id="description"
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                    />
                </Field>
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Save
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function CategoriesIndex({
    categories,
    filters: initialFilters,
}: {
    categories: Paginated<Category>;
    filters: { search: string };
}) {
    const { filters, update: updateFilter } = useFilters(
        index.url(),
        initialFilters,
    );
    const [editing, setEditing] = useState<Category | null>(null);
    const [open, setOpen] = useState(false);
    const [dialogKey, setDialogKey] = useState(0);

    function openDialog(category: Category | null) {
        setEditing(category);
        setDialogKey((key) => key + 1);
        setOpen(true);
    }

    return (
        <>
            <PageHeader
                title="Categories"
                description="Group products for browsing and reports."
                actions={
                    <Button onClick={() => openDialog(null)}>
                        <Plus />
                        New category
                    </Button>
                }
            />

            <Card>
                <div className="border-b border-slate-100 p-4">
                    <div className="relative max-w-sm">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            type="search"
                            placeholder="Search categories"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                updateFilter('search', e.target.value, true)
                            }
                        />
                    </div>
                </div>
                {categories.data.length === 0 ? (
                    <EmptyState icon={Tags} title="No categories yet" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Name</TH>
                                <TH>Description</TH>
                                <TH className="text-right">Products</TH>
                                <TH className="w-24" />
                            </tr>
                        </THead>
                        <TBody>
                            {categories.data.map((category) => (
                                <TR key={category.id}>
                                    <TD className="font-medium text-slate-900">
                                        {category.name}
                                    </TD>
                                    <TD>{category.description ?? '—'}</TD>
                                    <TD className="text-right tabular-nums">
                                        {category.products_count}
                                    </TD>
                                    <TD>
                                        <div className="flex justify-end">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Edit"
                                                onClick={() =>
                                                    openDialog(category)
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroy.url(category.id)}
                                                title={`Delete ${category.name}?`}
                                                message="Products in this category will become uncategorized."
                                            />
                                        </div>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={categories} />
            </Card>

            <CategoryDialog
                key={dialogKey}
                category={editing}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
