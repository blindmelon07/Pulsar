export type SubscriptionStatus =
    | 'trialing'
    | 'active'
    | 'grace'
    | 'read_only'
    | 'suspended';

export type Subscription = {
    status: SubscriptionStatus;
    status_label: string;
    plan: string;
    plan_label: string;
    ends_at: string | null;
    days_left: number | null;
    read_only: boolean;
    grace_ends_at: string | null;
};

export type PlanOption = {
    value: string;
    label: string;
    description: string;
    monthly_price: string;
    yearly_price: string;
    modules: string[];
    warehouse_limit: number | null;
    user_limit: number | null;
};

export type PlanLimitKey = 'users' | 'warehouses';

export type PlanLimits = {
    usage: Record<PlanLimitKey, number>;
    limits: Record<PlanLimitKey, number | null>;
    problems: Record<string, string[]>;
};
