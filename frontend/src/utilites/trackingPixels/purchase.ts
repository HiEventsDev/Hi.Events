import {Order} from '../../types';
import {safeLocalStorageGet, safeLocalStorageSet} from '../helpers';

const PURCHASE_HANDLED_KEY_PREFIX = 'hievents.purchaseTracked.';

export interface TrackedPurchase {
    orderId: string;
    value: number;
    currency: string;
}

type PurchaseOrder = Pick<Order, 'public_id' | 'status' | 'payment_status' | 'refund_status' | 'total_gross' | 'currency'>;

export const purchaseFromOrder = (order: PurchaseOrder | undefined): TrackedPurchase | null => {
    if (!order || order.status !== 'COMPLETED' || !order.currency) return null;
    if (order.refund_status && order.refund_status !== 'REFUND_FAILED') return null;

    const value = Number(order.total_gross ?? NaN);
    if (!Number.isFinite(value) || value < 0) return null;
    if (value > 0 && order.payment_status !== 'PAYMENT_RECEIVED') return null;

    return {orderId: order.public_id, value, currency: order.currency};
};

export const claimPurchase = (provider: string, orderId: string): boolean => {
    const key = `${PURCHASE_HANDLED_KEY_PREFIX}${provider}.${orderId}`;
    if (safeLocalStorageGet(key)) return false;
    safeLocalStorageSet(key, '1');
    return true;
};
