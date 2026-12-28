import {useMutation} from "@tanstack/react-query";
import {FinaliseOrderPayload, orderClientPublic} from "../../../../api/order.client.ts";
import {useNavigate, useParams, useSearchParams} from "react-router";
import {
    Button,
    Checkbox,
    NativeSelect,
    SegmentedControl,
    Skeleton,
    Text,
    TextInput,
    Tooltip
} from "@mantine/core";
import {IconArrowRight, IconCheck, IconCircleCheck, IconCircleX, IconClock} from "@tabler/icons-react";
import {t, Trans} from "@lingui/macro";
import {useForm} from "@mantine/form";
import {notifications} from "@mantine/notifications";
import {useGetOrderPublic} from "../../../../queries/useGetOrderPublic.ts";
import {useGetEventPublic} from "../../../../queries/useGetEventPublic.ts";
import {useGetEventQuestionsPublic} from "../../../../queries/useGetEventQuestionsPublic.ts";
import {CheckoutOrderQuestions, CheckoutProductQuestions, LockedFields} from "../../../common/CheckoutQuestion";
import {Event, IdParam, Question} from "../../../../types.ts";
import {useEffect, useState} from "react";
import {InputGroup} from "../../../common/InputGroup";
import {Card} from "../../../common/Card";
import {CheckoutContent} from "../../../layouts/Checkout/CheckoutContent";
import {CheckoutStepTitle} from "../../../layouts/Checkout/CheckoutStepTitle";
import {getConfig} from "../../../../utilites/config.ts";
import {HomepageInfoMessage} from "../../../common/HomepageInfoMessage";
import {InlineOrderSummary} from "../../../common/InlineOrderSummary";
import {eventCheckoutPath, eventHomepagePath} from "../../../../utilites/urlHelper.ts";
import {showInfo} from "../../../../utilites/notifications.tsx";
import {getEmbedMode} from "../../../../utilites/iframeResize.ts";
import {getCountryOptions} from "../../../../utilites/localizedNames.ts";
import classes from "./CollectInformation.module.scss";
import {trackEvent, AnalyticsEvents} from "../../../../utilites/analytics.ts";
import {clearWaitlistJoinedForEvent} from "../../../../hooks/useWaitlistJoined.ts";
import {useCheckoutPrefill, CheckoutPrefill} from "../../../../hooks/useCheckoutPrefill.ts";
import {UserGeneratedContent} from "../../../common/UserGeneratedContent";
import {PhoneNumberInput} from "../../../common/PhoneNumberInput";
import {isValidPhoneNumber} from "libphonenumber-js";
import {getSmsConsentTerms, isInTextMessageCountry} from "../../../../utilites/phoneNumber.ts";
import {answersByQuestionId, findDisqualifyingQuestion, indexQuestions} from "../../../../utilites/questionLogic.ts";

const LoadingSkeleton = () =>
    (
        <CheckoutContent>
            <Skeleton mb={20} height={200}/>
            <Skeleton mb={20} height={200}/>
            <Skeleton mb={20} height={200}/>
        </CheckoutContent>
    );

interface IneligibleAnswer {
    question: Question;
    scope: 'order' | number;
}

export const CollectInformation = () => {
    const {eventId, orderShortId} = useParams();
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const isFromWaitlist = searchParams.get('waitlist') === 'true';
    const {prefill, lock} = useCheckoutPrefill();
    const isLocked = (field: keyof CheckoutPrefill) => lock && prefill[field] !== undefined;
    const {
        isFetched: isOrderFetched,
        data: order,
        data: {order_items: orderItems} = {},
        isError: isOrderError,
        error: orderError,
    } = useGetOrderPublic(eventId, orderShortId, ['event']);
    const orderOccurrenceIds = Array.from(new Set(
        (orderItems ?? []).map(item => item.event_occurrence_id).filter((id): id is number => id != null)
    ));
    const orderOccurrenceId = orderOccurrenceIds.length === 1 ? orderOccurrenceIds[0] : null;
    const {
        data: event,
        data: {product_categories: productCategories} = {},
        isFetched: isEventFetched,
        isError: isEventError,
    } = useGetEventPublic(eventId, isOrderFetched, !!order?.promo_code, order?.promo_code ?? null, orderOccurrenceId);
    const {
        data: questions,
        isFetched: isQuestionsFetched,
        isError: isQuestionsError
    } = useGetEventQuestionsPublic(eventId);
    const productQuestions = questions?.filter(question => question.belongs_to === "PRODUCT");
    const orderQuestions = questions?.filter(question => question.belongs_to === "ORDER");
    const products = productCategories?.flatMap(category => category.products);
    const requireBillingAddress = event?.settings?.require_billing_address;
    const isPerOrderCollection = event?.settings?.attendee_details_collection_method === 'PER_ORDER';
    const allowCopyToAllAttendees = event?.settings?.allow_copy_details_to_all_attendees ?? true;
    const phoneCollection = event?.settings?.phone_collection ?? 'OFF';
    const collectsPhone = phoneCollection !== 'OFF';
    const asksForSmsConsent = collectsPhone && !!event?.settings?.show_sms_opt_in;
    const organizerName = event?.organizer?.name || t`this organizer`;
    const [copyOption, setCopyOption] = useState<'none' | 'first' | 'all'>('none');

    const isEmailValid = (email: string) => {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    };

    const EmailCheckIcon = () => (
        <IconCircleCheck size={18} style={{color: 'var(--primary-color, #10B981)'}}/>
    );

    let productIndex = 0;

    const form = useForm({
        initialValues: {
            order: {
                first_name: "",
                last_name: "",
                email: "",
                email_confirmation: "",
                phone: "",
                address: {},
                questions: {},
                opted_into_marketing: false,
                sms_opted_in: false,
            },
            products: [{
                first_name: "",
                last_name: "",
                email: "",
                email_confirmation: "",
                product_price_id: "",
                product_id: "",
                questions: {},
            }],
        },
        validate: {
            order: {
                email_confirmation: (value, values) =>
                    value !== values.order.email ? t`Email addresses do not match` : null,
                phone: (value) => {
                    if (!collectsPhone) {
                        return null;
                    }
                    if (!value) {
                        return phoneCollection === 'REQUIRED' ? t`Mobile number is required` : null;
                    }
                    return isValidPhoneNumber(value) ? null : t`Enter a valid mobile number`;
                },
            },
            products: {
                email_confirmation: (value, values, path) => {
                    const index = parseInt(path.split('.')[1]);
                    const product = values.products[index];
                    if (product && product.email !== value) {
                        return t`Email addresses do not match`;
                    }
                    return null;
                },
            },
        },
        validateInputOnBlur: true,
    });

    const offersSmsOptIn = asksForSmsConsent && isInTextMessageCountry(form.values.order.phone);

    useEffect(() => {
        if (!offersSmsOptIn && form.values.order.sms_opted_in) {
            form.setFieldValue('order.sms_opted_in', false);
        }
    }, [offersSmsOptIn]);

    const getTicketAttendeeIndices = (): number[] => {
        if (!products || !form.values.products) return [];

        const attendeeProductIds = new Set<IdParam>(
            products
                .filter(product => product && product.product_type === 'TICKET')
                .map(product => product!.id)
        );

        return form.values.products
            .map((product, index) => attendeeProductIds.has(product.product_id) ? index : -1)
            .filter(index => index !== -1);
    };

    const getFirstTicketAttendeeIndex = (): number => {
        const indices = getTicketAttendeeIndices();
        return indices.length > 0 ? indices[0] : -1;
    };

    const totalTicketAttendees = getTicketAttendeeIndices().length;

    const areOrderDetailsComplete = () => {
        const {first_name, last_name, email} = form.values.order;
        return first_name.trim() !== '' && last_name.trim() !== '' && isEmailValid(email);
    };

    const copyDetailsToAttendees = (option: 'none' | 'first' | 'all') => {
        if (!products) return;

        const ticketIndices = getTicketAttendeeIndices();
        if (ticketIndices.length === 0) return;

        const updatedProducts = form.values.products.map((product, index) => {
            const isTicketAttendee = ticketIndices.includes(index);
            const isFirst = index === ticketIndices[0];
            const shouldCopy = option === 'all' ? isTicketAttendee : (option === 'first' && isFirst);

            if (isTicketAttendee) {
                if (shouldCopy) {
                    return {
                        ...product,
                        first_name: form.values.order.first_name,
                        last_name: form.values.order.last_name,
                        email: form.values.order.email,
                        email_confirmation: form.values.order.email,
                    };
                } else {
                    return {
                        ...product,
                        first_name: "",
                        last_name: "",
                        email: "",
                        email_confirmation: "",
                    };
                }
            }
            return product;
        });

        form.setValues({
            ...form.values,
            products: updatedProducts,
        });
    };

    const handleCopyOptionChange = (value: string) => {
        const option = value as 'none' | 'first' | 'all';

        if (option !== 'none' && !areOrderDetailsComplete()) {
            return;
        }

        setCopyOption(option);
        copyDetailsToAttendees(option);
    };

    useEffect(() => {
        if (copyOption !== 'none' && !areOrderDetailsComplete()) {
            setCopyOption('none');
            copyDetailsToAttendees('none');
        }
    }, [form.values.order.first_name, form.values.order.last_name, form.values.order.email]);

    const mutation = useMutation({
        mutationFn: (orderData: FinaliseOrderPayload) => orderClientPublic.finaliseOrder(Number(eventId), String(orderShortId), orderData),

        onSuccess: (data) => {
            const nextPage = order?.is_payment_required ? 'payment' : 'summary';
            if (nextPage === 'summary') {
                trackEvent(AnalyticsEvents.PURCHASE_COMPLETED_FREE);
            }
            navigate(eventCheckoutPath(eventId, data.data.short_id, nextPage));
        },

        onError: (error: any) => {
            if (error?.response?.data?.errors && Object.keys(error?.response?.data?.errors).length > 0) {
                form.setErrors(error.response.data.errors);
            } else if (error?.response?.data?.message) {
                notifications.show({
                    message: error?.response?.data?.message,
                });

                if (error.response.status === 409 && getEmbedMode() !== 'modal') {
                    navigate(eventHomepagePath(event as Event));
                }
            }
        }
    });

    const createProductIdToQuestionMap = () => {
        const productIdToQuestionMap = new Map();

        productQuestions?.forEach(question => {
            question.product_ids?.forEach(id => {
                const existingQuestions = productIdToQuestionMap.get(id);
                productIdToQuestionMap.set(
                    id,
                    existingQuestions ? [...existingQuestions, question] : [question]
                );
            });
        });

        return productIdToQuestionMap;
    }

    const seatsForItem = (orderItemId?: number) =>
        (order?.seats ?? []).filter(seat => seat.order_item_id === orderItemId);

    const createProductsAndQuestions = (productIdToQuestionMap: Map<number, Question[]>) => {
        const products: any = [];

        orderItems?.forEach(orderItem => {
            Array.from(Array(orderItem?.quantity)).map((_, ticketIndex) => {
                products.push({
                    product_price_id: orderItem?.product_price_id,
                    product_id: orderItem?.product_id,
                    seat_uid: seatsForItem(orderItem?.id)[ticketIndex]?.seat_uid,
                    first_name: "",
                    last_name: "",
                    email: "",
                    email_confirmation: "",
                    questions: productIdToQuestionMap.get(orderItem?.product_id)?.map((question: Question) => {
                        return {
                            question_id: question.id,
                            response: {},
                        }
                    })
                });
            });
        });

        return products;
    }

    const createFormOrderQuestions = () => {
        const formOrderQuestions: any = [];

        orderQuestions?.forEach(orderQuestion => {
            formOrderQuestions.push({
                question_id: orderQuestion.id,
                response: {},
            });
        });

        return formOrderQuestions;
    }

    const findIneligibleAnswer = (): IneligibleAnswer | undefined => {
        const questionsById = indexQuestions(questions ?? []);
        const orderAnswers = answersByQuestionId(form.values.order?.questions);
        const ineligibleOrderQuestion = findDisqualifyingQuestion(orderQuestions ?? [], questionsById, orderAnswers);

        if (ineligibleOrderQuestion) {
            return {question: ineligibleOrderQuestion, scope: 'order'};
        }

        const entries: { product_id?: number | string; questions?: unknown }[] = form.values.products ?? [];

        for (const [index, entry] of entries.entries()) {
            const question = findDisqualifyingQuestion(
                (productQuestions ?? []).filter(candidate => candidate.product_ids?.includes(Number(entry.product_id))),
                questionsById,
                orderAnswers,
                answersByQuestionId(entry.questions),
                Number(entry.product_id),
            );

            if (question) {
                return {question, scope: index};
            }
        }

        return undefined;
    };

    const handleSubmit = (values: any) => {
        mutation.mutate(values);
    };

    useEffect(() => {
        if (isEventFetched && isOrderFetched && isQuestionsFetched && productQuestions && orderQuestions) {
            const builtProducts = createProductsAndQuestions(createProductIdToQuestionMap());
            const formOrderQuestions = createFormOrderQuestions();

            const orderPrefill = {
                ...(prefill.first_name !== undefined && {first_name: prefill.first_name}),
                ...(prefill.last_name !== undefined && {last_name: prefill.last_name}),
                ...(prefill.email !== undefined && {email: prefill.email, email_confirmation: prefill.email}),
            };
            const buyerPrefill = {
                ...orderPrefill,
                ...(prefill.phone !== undefined && {phone: prefill.phone}),
            };

            const ticketProductIds = new Set(
                (products ?? [])
                    .filter(product => product && product.product_type === 'TICKET')
                    .map(product => product!.id)
            );

            const prefilledProducts = builtProducts.map((product: any) =>
                (!isPerOrderCollection && ticketProductIds.has(product.product_id))
                    ? {...product, ...orderPrefill}
                    : product
            );

            form.setValues({
                ...form.values,
                products: prefilledProducts,
                order: {
                    ...form.values.order,
                    ...buyerPrefill,
                    questions: formOrderQuestions,
                },
            });
        }
    }, [isEventFetched, isOrderFetched, isQuestionsFetched]);

    useEffect(() => {
        if (order?.status === 'RESERVED' && order.payment_link_created_at && !order.is_expired) {
            navigate(eventCheckoutPath(eventId, order.short_id, 'payment'), {replace: true});
        }
    }, [order?.status, order?.payment_link_created_at]);

    useEffect(() => {
        if ((order && event) && order?.is_expired && getEmbedMode() !== 'modal') {
            showInfo(t`This order has expired. Please start again.`);
            navigate(`/event/${eventId}/${event.slug}`);
        }
    }, [order, event]);

    if (!isEventFetched || !isOrderFetched) {
        return <LoadingSkeleton/>
    }

    if (order?.status === 'ABANDONED') {
        return <HomepageInfoMessage
            status="cancelled"
            message={t`Order was cancelled`}
            subtitle={t`This order was abandoned. You can start a new order anytime.`}
            link={eventHomepagePath(event as Event)}
            linkText={t`Back to Event`}
        />;
    }

    if (order?.payment_status === 'AWAITING_PAYMENT') {
        return <HomepageInfoMessage
            status="awaiting_payment"
            message={t`Waiting for payment`}
            subtitle={t`Complete your payment to secure your tickets.`}
            link={eventCheckoutPath(eventId, orderShortId, 'payment')}
            linkText={t`Complete Payment`}
        />;
    }

    if (order?.status === 'COMPLETED') {
        return <HomepageInfoMessage
            status="success"
            message={t`Order complete`}
            subtitle={t`Your tickets have been confirmed.`}
            link={eventCheckoutPath(eventId, orderShortId, 'summary')}
            linkText={t`View Order Details`}
        />;
    }

    if (order?.status === 'CANCELLED') {
        return <HomepageInfoMessage
            status="cancelled"
            message={t`Order cancelled`}
            subtitle={t`This order was cancelled. You can start a new order anytime.`}
            link={eventHomepagePath(event as Event)}
            linkText={t`Back to Event`}
        />;
    }

    if (isOrderError && orderError?.response?.status === 404) {
        if (isFromWaitlist && eventId) {
            clearWaitlistJoinedForEvent(eventId);
        }

        return (
            <HomepageInfoMessage
                status="not_found"
                message={isFromWaitlist ? t`Waitlist offer expired` : t`Order not found`}
                subtitle={isFromWaitlist
                    ? t`Your waitlist offer has expired and we were unable to complete your order. Please rejoin the waitlist to be notified when more spots become available.`
                    : t`We couldn't find this order. It may have been removed.`}
                link={eventHomepagePath(event as Event)}
                linkText={t`Go to Event Page`}
            />
        );
    }

    if (isOrderError || isEventError || isQuestionsError) {
        return (
            <HomepageInfoMessage
                status="error"
                message={t`Something went wrong`}
                subtitle={t`We hit a snag loading this page. Please try again.`}
                link={eventHomepagePath(event as Event)}
                linkText={t`Back to Event`}
            />
        );
    }

    const orderRequiresAttendeeDetails = orderItems?.some(orderItem => {
        const product = products?.find(product => product!.id === orderItem.product_id);
        return product?.product_type === 'TICKET';
    });

    const ineligibleAnswer = findIneligibleAnswer();
    const isAttendeeLocked = (attendeeIndex: number) => ineligibleAnswer !== undefined
        && (ineligibleAnswer.scope === 'order' || attendeeIndex > ineligibleAnswer.scope);

    return (
        <form onSubmit={form.onSubmit(handleSubmit)}>

            <CheckoutContent>
                <CheckoutStepTitle
                    title={t`Details`}
                    subtitle={order?.is_payment_required
                        ? t`Next: payment`
                        : t`Next: review your order`}
                />

                {isFromWaitlist && (
                    <div className={classes.waitlistBanner}>
                        <div className={classes.waitlistBannerIcon}>
                            <IconClock size={22}/>
                        </div>
                        <div>
                            <p className={classes.waitlistBannerTitle}>
                                {t`You've been offered a spot!`}
                            </p>
                            <p className={classes.waitlistBannerText}>
                                {t`Complete your order to secure your tickets. This offer is time-limited, so don't wait too long.`}
                            </p>
                        </div>
                    </div>
                )}

                {(event && order) && (
                    <InlineOrderSummary event={event} order={order} defaultExpanded={true}/>
                )}

                <h2 className={classes.sectionHeading}>
                    {t`Your Details`}
                </h2>
                <p className={classes.sectionHelper}>
                    {t`We'll send your tickets to this email`}
                </p>

                <Card>
                    <InputGroup>
                        <TextInput
                            withAsterisk
                            label={t`First Name`}
                            placeholder={t`First name`}
                            disabled={isLocked('first_name')}
                            {...form.getInputProps("order.first_name")}
                        />
                        <TextInput
                            withAsterisk
                            label={t`Last Name`}
                            placeholder={t`Last Name`}
                            disabled={isLocked('last_name')}
                            {...form.getInputProps("order.last_name")}
                        />
                    </InputGroup>

                    <InputGroup>
                        <TextInput
                            withAsterisk
                            type={"email"}
                            label={t`Email Address`}
                            placeholder={t`Email Address`}
                            disabled={isLocked('email')}
                            rightSection={isEmailValid(form.values.order.email) ? <EmailCheckIcon/> : null}
                            {...form.getInputProps("order.email")}
                        />
                        <TextInput
                            withAsterisk
                            type={"email"}
                            label={t`Confirm Email Address`}
                            placeholder={t`Confirm Email Address`}
                            disabled={isLocked('email')}
                            rightSection={isEmailValid(form.values.order.email_confirmation) ? <EmailCheckIcon/> : null}
                            {...form.getInputProps("order.email_confirmation")}
                        />
                    </InputGroup>

                    {collectsPhone && (
                        <PhoneNumberInput
                            label={t`Mobile Number`}
                            withAsterisk={phoneCollection === 'REQUIRED'}
                            disabled={isLocked('phone')}
                            defaultCountry={event?.event_location?.location?.structured_address?.country}
                            {...form.getInputProps("order.phone")}
                        />
                    )}

                    {orderRequiresAttendeeDetails && !isPerOrderCollection && totalTicketAttendees > 0 && !lock && (
                        <div className={classes.copyDetailsSection}>
                            {totalTicketAttendees === 1 ? (
                                <Tooltip
                                    label={t`Fill in your details above first`}
                                    disabled={areOrderDetailsComplete()}
                                    position="top-start"
                                    withArrow
                                >
                                    <div style={{display: 'inline-block'}}>
                                        <Checkbox
                                            size="sm"
                                            label={t`Copy details to first attendee`}
                                            checked={copyOption === 'first'}
                                            disabled={!areOrderDetailsComplete()}
                                            onChange={(e) => handleCopyOptionChange(e.currentTarget.checked ? 'first' : 'none')}
                                        />
                                    </div>
                                </Tooltip>
                            ) : (
                                <div className={classes.copyDetailsMultiple}>
                                    <Text size="sm" c="dimmed"
                                          className={classes.copyLabel}>{t`Copy my details to:`}</Text>
                                    <Tooltip
                                        label={t`Fill in your details above first`}
                                        disabled={areOrderDetailsComplete()}
                                        withArrow
                                    >
                                        <SegmentedControl
                                            size="xs"
                                            value={copyOption}
                                            onChange={handleCopyOptionChange}
                                            disabled={!areOrderDetailsComplete()}
                                            data={[
                                                {label: t`None`, value: 'none'},
                                                {label: t`First attendee`, value: 'first'},
                                                ...(allowCopyToAllAttendees ? [{label: t`All attendees`, value: 'all'}] : []),
                                            ]}
                                        />
                                    </Tooltip>
                                </div>
                            )}
                        </div>
                    )}

                    {requireBillingAddress && (
                        <>
                            <h3 style={{marginBottom: 5}}>
                                {t`Billing Address`}
                            </h3>

                            <InputGroup>
                                <TextInput
                                    withAsterisk
                                    label={t`Address Line 1`}
                                    placeholder={t`Address Line 1`}
                                    {...form.getInputProps("order.address.address_line_1")}
                                />
                                <TextInput
                                    label={t`Address Line 2`}
                                    placeholder={t`Address Line 2`}
                                    {...form.getInputProps("order.address.address_line_2")}
                                />
                            </InputGroup>

                            <InputGroup>
                                <TextInput
                                    withAsterisk
                                    label={t`City`}
                                    placeholder={t`City`}
                                    {...form.getInputProps("order.address.city")}
                                />
                                <TextInput
                                    withAsterisk
                                    label={t`State or Region`}
                                    placeholder={t`State or Region`}
                                    {...form.getInputProps("order.address.state_or_region")}
                                />
                            </InputGroup>

                            <InputGroup>
                                <TextInput
                                    label={t`ZIP / Postal Code`}
                                    placeholder={t`ZIP or Postal Code`}
                                    {...form.getInputProps("order.address.zip_or_postal_code")}
                                />
                                <NativeSelect
                                    withAsterisk
                                    label={t`Country`}
                                    data={getCountryOptions()}
                                    {...form.getInputProps("order.address.country")}
                                />
                            </InputGroup>
                        </>
                    )}

                    {orderQuestions && <CheckoutOrderQuestions form={form} questions={orderQuestions} allQuestions={questions}/>}

                    {event?.settings?.show_marketing_opt_in && (
                        <LockedFields locked={ineligibleAnswer?.scope === 'order'}>
                            <Checkbox
                                mt="md"
                                label={asksForSmsConsent
                                    ? t`Email me news and updates from ${organizerName}`
                                    : t`Keep me updated on news and events from ${event?.organizer?.name || t`this organizer`}`}
                                {...form.getInputProps('order.opted_into_marketing', {type: 'checkbox'})}
                            />
                        </LockedFields>
                    )}

                    {offersSmsOptIn && (
                        <LockedFields locked={ineligibleAnswer?.scope === 'order'}>
                            <Checkbox
                                mt="md"
                                label={t`Text me news and updates from ${organizerName}`}
                                description={getSmsConsentTerms(form.values.order.phone)}
                                styles={{description: {color: 'var(--checkout-text-primary, var(--mantine-color-gray-7))'}}}
                                data-testid="checkout-sms-opt-in"
                                {...form.getInputProps('order.sms_opted_in', {type: 'checkbox'})}
                            />
                        </LockedFields>
                    )}
                </Card>

                {orderItems?.map(orderItem => {
                    const product = products?.find(product => product!.id === orderItem.product_id);
                    const productRequiresDetails = product?.product_type === 'TICKET' && !isPerOrderCollection;
                    const productHasQuestions = productQuestions?.some(question => question.product_ids?.includes(orderItem.product_id));

                    if (!product) {
                        return null;
                    }

                    if (!productRequiresDetails && !productHasQuestions) {
                        productIndex += orderItem.quantity ?? 0;
                        return null;
                    }

                    return (
                        <div key={orderItem.product_id + orderItem.id} className={classes.ticketSection}>
                            <div className={classes.ticketTypeHeader}>
                                <h3>{orderItem?.item_name}</h3>
                                <span className={classes.ticketCountBadge}>
                                    {orderItem.quantity === 1
                                        ? t`1 ticket`
                                        : t`${orderItem.quantity} tickets`}
                                </span>
                            </div>
                            {Array.from(Array(orderItem?.quantity)).map((_, index) => {
                                const currentProductIndex = productIndex;
                                const ticketIndices = getTicketAttendeeIndices();
                                const isTicketAttendee = ticketIndices.includes(currentProductIndex);
                                const isFirstTicketAttendee = currentProductIndex === getFirstTicketAttendeeIndex();
                                const isCopied = isTicketAttendee && (
                                    copyOption === 'all' || (copyOption === 'first' && isFirstTicketAttendee)
                                );

                                const currentProduct = form.values.products[currentProductIndex];
                                const valuesMatchOrder = currentProduct &&
                                    currentProduct.first_name === form.values.order.first_name &&
                                    currentProduct.last_name === form.values.order.last_name &&
                                    currentProduct.email === form.values.order.email;

                                const showCopiedBadge = isCopied && productRequiresDetails && valuesMatchOrder;

                                const productInputs = (
                                    <LockedFields key={`${orderItem.id} ${index}`} locked={isAttendeeLocked(currentProductIndex)}>
                                        <Card className={classes.attendeeCard}>
                                            <div className={classes.attendeeCardHeader}>
                                                <div className={classes.attendeeHeaderLeft}>
                                                    <div className={classes.attendeeNumber}>
                                                        {index + 1}
                                                    </div>
                                                    <div className={classes.attendeeInfo}>
                                                        <h4>
                                                            {product.product_type === 'TICKET' ? t`Attendee` : t`Item`} {index + 1}
                                                        </h4>
                                                        <span className={classes.attendeeTicketType}>
                                                            {[orderItem?.item_name, seatsForItem(orderItem?.id)[index]?.seat_label]
                                                                .filter(Boolean).join(' · ')}
                                                        </span>
                                                    </div>
                                                </div>
                                                {showCopiedBadge && (
                                                    <span className={classes.copiedBadge}>
                                                        {t`Copied from above`}
                                                    </span>
                                                )}
                                            </div>

                                            {productRequiresDetails && (
                                                <>
                                                    <InputGroup>
                                                        <TextInput
                                                            withAsterisk
                                                            label={t`First Name`}
                                                            placeholder={t`First name`}
                                                            disabled={isLocked('first_name')}
                                                            {...form.getInputProps(`products.${currentProductIndex}.first_name`)}
                                                        />
                                                        <TextInput
                                                            withAsterisk
                                                            label={t`Last Name`}
                                                            placeholder={t`Last Name`}
                                                            disabled={isLocked('last_name')}
                                                            {...form.getInputProps(`products.${currentProductIndex}.last_name`)}
                                                        />
                                                    </InputGroup>

                                                    <InputGroup>
                                                        <TextInput
                                                            withAsterisk
                                                            type={"email"}
                                                            label={t`Email Address`}
                                                            placeholder={t`Email Address`}
                                                            disabled={isLocked('email')}
                                                            rightSection={isEmailValid(form.values.products[currentProductIndex]?.email || '') ?
                                                                <EmailCheckIcon/> : null}
                                                            {...form.getInputProps(`products.${currentProductIndex}.email`)}
                                                        />
                                                        <TextInput
                                                            withAsterisk
                                                            type={"email"}
                                                            label={t`Confirm Email Address`}
                                                            placeholder={t`Confirm Email Address`}
                                                            disabled={isLocked('email')}
                                                            rightSection={isEmailValid(form.values.products[currentProductIndex]?.email_confirmation || '') ?
                                                                <EmailCheckIcon/> : null}
                                                            {...form.getInputProps(`products.${currentProductIndex}.email_confirmation`)}
                                                        />
                                                    </InputGroup>
                                                </>
                                            )}

                                            {productQuestions &&
                                                <CheckoutProductQuestions
                                                    index={currentProductIndex}
                                                    product={product}
                                                    form={form}
                                                    questions={productQuestions}
                                                    allQuestions={questions}/>}
                                        </Card>
                                    </LockedFields>
                                );

                                productIndex++;

                                return productInputs;
                            })}
                        </div>
                    );
                })}

                {!!event?.settings?.pre_checkout_message && (
                    <Card>
                        <UserGeneratedContent html={event?.settings?.pre_checkout_message}/>
                    </Card>
                )}

                <div className={classes.checkoutActions}>
                    <Button
                        className={classes.continueButton}
                        loading={mutation.isPending}
                        disabled={!!ineligibleAnswer}
                        type="submit"
                        rightSection={order?.is_payment_required ? <IconArrowRight size={18}/> : undefined}
                        leftSection={!order?.is_payment_required ? <IconCheck size={18}/> : undefined}
                    >
                        {order?.is_payment_required ? t`Continue to Payment` : t`Complete Order`}
                    </Button>
                    {ineligibleAnswer && (
                        <div className={classes.ineligibleHint} data-testid="checkout-ineligible-hint">
                            <IconCircleX size={18} className={classes.ineligibleHintIcon} aria-hidden/>
                            <p className={classes.ineligibleHintText}>
                                {ineligibleAnswer.question.disqualification_message
                                    || t`This answer means you can't register for this event.`}
                                {getEmbedMode() !== 'modal' && (
                                    <button
                                        type="button"
                                        className={classes.ineligibleHintAction}
                                        onClick={() => navigate(eventHomepagePath(event as Event))}
                                    >
                                        {t`Leave checkout`}
                                    </button>
                                )}
                            </p>
                        </div>
                    )}
                    {!!getConfig('VITE_TOS_URL') && (
                        <p className={classes.tosNotice}>
                            <Trans>
                                By continuing, you agree to the{' '}
                                <a
                                    href={getConfig('VITE_TOS_URL', 'https://hi.events/terms-of-service') as string}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    {getConfig('VITE_APP_NAME', 'Hi.Events')} Terms of Service
                                </a>
                            </Trans>
                        </p>
                    )}
                </div>

            </CheckoutContent>
        </form>
    );
}

export default CollectInformation;
