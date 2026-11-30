import type {
    TransferProduct,
    TransferWarehouse,
} from '@/components/distribution/transfer-editor';
import { TransferEditor } from '@/components/distribution/transfer-editor';
import { PageHeader } from '@/components/page-header';
import { Card, CardBody } from '@/components/ui/card';
import { index, store } from '@/routes/stock-transfers';

export default function StockTransferCreate({
    warehouses,
    products,
    defaults,
}: {
    warehouses: TransferWarehouse[];
    products: TransferProduct[];
    defaults: { to_warehouse_id: number | null };
}) {
    return (
        <>
            <PageHeader
                title="New stock transfer"
                description="Saved as a draft. Dispatch it when the goods leave."
                backHref={index.url()}
            />
            <Card className="max-w-3xl">
                <CardBody>
                    <TransferEditor
                        url={store.url()}
                        method="post"
                        warehouses={warehouses}
                        products={products}
                        initial={{
                            from_warehouse_id:
                                warehouses.find(
                                    (warehouse) => warehouse.type === 'main',
                                )?.id ?? '',
                            to_warehouse_id: defaults.to_warehouse_id ?? '',
                            notes: '',
                            items: [{ product_id: '', quantity: '' }],
                        }}
                    />
                </CardBody>
            </Card>
        </>
    );
}
