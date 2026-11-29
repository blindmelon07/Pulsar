import { useForm } from '@inertiajs/react';
import { Lock, Plus, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input } from '@/components/ui/input';
import { destroy, store, update } from '@/routes/roles';

type RoleRow = {
    id: number;
    name: string;
    users_count: number;
    is_locked: boolean;
    permissions: string[];
};

type PermissionGroup = {
    group: string;
    permissions: { name: string; label: string }[];
};

const builtInRoles = ['admin', 'manager', 'cashier', 'warehouse', 'agent'];

function PermissionChecklist({
    groups,
    selected,
    disabled,
    onChange,
}: {
    groups: PermissionGroup[];
    selected: string[];
    disabled?: boolean;
    onChange: (permissions: string[]) => void;
}) {
    return (
        <div className="grid gap-5 sm:grid-cols-2">
            {groups.map((group) => (
                <div key={group.group}>
                    <p className="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                        {group.group}
                    </p>
                    <div className="flex flex-col gap-2">
                        {group.permissions.map((permission) => (
                            <Checkbox
                                key={permission.name}
                                id={`perm-${permission.name}`}
                                label={permission.label}
                                disabled={disabled}
                                checked={selected.includes(permission.name)}
                                onChange={(e) =>
                                    onChange(
                                        e.target.checked
                                            ? [...selected, permission.name]
                                            : selected.filter(
                                                  (name) =>
                                                      name !== permission.name,
                                              ),
                                    )
                                }
                            />
                        ))}
                    </div>
                </div>
            ))}
        </div>
    );
}

function RoleCard({
    role,
    groups,
}: {
    role: RoleRow;
    groups: PermissionGroup[];
}) {
    const { data, setData, put, processing, isDirty } = useForm({
        name: role.name,
        permissions: role.permissions,
    });
    const isBuiltIn = builtInRoles.includes(role.name);

    function submit(event: FormEvent) {
        event.preventDefault();
        put(update.url(role.id), { preserveScroll: true });
    }

    return (
        <Card>
            <CardHeader
                title={role.name.charAt(0).toUpperCase() + role.name.slice(1)}
                description={`${role.users_count} user${role.users_count === 1 ? '' : 's'}`}
                actions={
                    <div className="flex items-center gap-2">
                        {role.is_locked && (
                            <Badge tone="violet">
                                <Lock className="mr-1 size-3" />
                                All permissions
                            </Badge>
                        )}
                        {isBuiltIn && !role.is_locked && (
                            <Badge>Built-in</Badge>
                        )}
                        {!isBuiltIn && role.users_count === 0 && (
                            <ConfirmDelete
                                iconOnly
                                url={destroy.url(role.id)}
                                title={`Delete role ${role.name}?`}
                                message="This cannot be undone."
                            />
                        )}
                    </div>
                }
            />
            <CardBody>
                <form onSubmit={submit} className="flex flex-col gap-5">
                    <PermissionChecklist
                        groups={groups}
                        selected={
                            role.is_locked
                                ? groups.flatMap((group) =>
                                      group.permissions.map((p) => p.name),
                                  )
                                : data.permissions
                        }
                        disabled={role.is_locked}
                        onChange={(permissions) =>
                            setData('permissions', permissions)
                        }
                    />
                    {!role.is_locked && (
                        <div className="flex justify-end">
                            <Button
                                type="submit"
                                size="sm"
                                disabled={processing || !isDirty}
                            >
                                Save permissions
                            </Button>
                        </div>
                    )}
                </form>
            </CardBody>
        </Card>
    );
}

export default function RolesIndex({
    roles,
    permissionGroups,
}: {
    roles: RoleRow[];
    permissionGroups: PermissionGroup[];
}) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        permissions: [] as string[],
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setOpen(false);
            },
        });
    }

    return (
        <>
            <PageHeader
                title="Roles and permissions"
                description="Admins can do everything. Other roles get exactly the permissions ticked here."
                actions={
                    <Button onClick={() => setOpen(true)}>
                        <Plus />
                        New role
                    </Button>
                }
            />

            <div className="flex flex-col gap-6">
                {roles.map((role) => (
                    <RoleCard
                        key={`${role.id}-${role.permissions.join(',')}`}
                        role={role}
                        groups={permissionGroups}
                    />
                ))}
            </div>

            <Dialog
                open={open}
                onClose={() => setOpen(false)}
                title="New role"
                className="max-w-2xl"
            >
                <form onSubmit={submit} className="flex flex-col gap-5">
                    <Field
                        label="Name"
                        htmlFor="role-name"
                        error={errors.name}
                        hint="Lowercase letters, numbers, dashes or underscores."
                        required
                    >
                        <Input
                            id="role-name"
                            autoFocus
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                        />
                    </Field>
                    <PermissionChecklist
                        groups={permissionGroups}
                        selected={data.permissions}
                        onChange={(permissions) =>
                            setData('permissions', permissions)
                        }
                    />
                    <div className="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            <ShieldCheck />
                            Create role
                        </Button>
                    </div>
                </form>
            </Dialog>
        </>
    );
}
