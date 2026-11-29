import { Link } from '@inertiajs/react';
import { Plus, Search, Users } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge, StatusBadge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { create, edit, index } from '@/routes/users';
import type { Paginated } from '@/types';

type UserRow = {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    roles: string[];
};

export default function UsersIndex({
    users,
    filters: initialFilters,
}: {
    users: Paginated<UserRow>;
    filters: { search: string };
}) {
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Users"
                description="People who can sign in, and the roles that decide what they can do."
                actions={
                    <Link href={create.url()} className={buttonClasses()}>
                        <Plus />
                        New user
                    </Link>
                }
            />

            <Card>
                <div className="border-b border-slate-100 p-4">
                    <div className="relative max-w-sm">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            type="search"
                            placeholder="Search name or email"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                update('search', e.target.value, true)
                            }
                        />
                    </div>
                </div>
                {users.data.length === 0 ? (
                    <EmptyState icon={Users} title="No users found" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Name</TH>
                                <TH>Email</TH>
                                <TH>Roles</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {users.data.map((user) => (
                                <TR key={user.id}>
                                    <TD>
                                        <Link
                                            href={edit.url(user.id)}
                                            className="font-medium text-slate-900 hover:text-primary"
                                        >
                                            {user.name}
                                        </Link>
                                    </TD>
                                    <TD>{user.email}</TD>
                                    <TD>
                                        <div className="flex flex-wrap gap-1">
                                            {user.roles.length === 0 && '—'}
                                            {user.roles.map((role) => (
                                                <Badge
                                                    key={role}
                                                    tone="violet"
                                                    className="capitalize"
                                                >
                                                    {role}
                                                </Badge>
                                            ))}
                                        </div>
                                    </TD>
                                    <TD>
                                        <StatusBadge active={user.is_active} />
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={users} />
            </Card>
        </>
    );
}
