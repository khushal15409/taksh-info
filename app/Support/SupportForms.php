<?php

namespace App\Support;

use App\Models\DeliveryBoyJoinRequest;

/**
 * The enquiry forms the website offers (delivery partner, vendor, development request): their wording and fields. A field is
 * [name, label, type, options] with an optional 'required', 'hint', 'wide', 'maxlength' and 'value'. The rules that check them are in
 * App\Http\Requests\Web\Support\*; what each form sends to the admin's queues is in SupportPageController.
 */
final class SupportForms
{
    public const KINDS = ['Create Application', 'Create Website', 'Both'];
    public const BUDGETS = ['Under ₹50,000', '₹50,000 - ₹2,00,000', '₹2,00,000 - ₹5,00,000', 'Above ₹5,00,000'];
    public const TIMELINES = ['Within 1 month', '1-3 months', '3-6 months', 'Flexible'];

    /** @param list<string> $categories names for the vendor's "main category" (the catalogue's categories when there are any) */
    public static function get(string $key, array $categories = []): ?array
    {
        $f = fn (string $name, string $label, string $type = 'text', array $extra = []) => ['name' => $name, 'label' => $label, 'type' => $type] + $extra;
        $phone = ['inputmode' => 'tel'];

        return [
            'delivery' => [
                'title' => 'Join as Delivery Partner', 'emoji' => '🛵', 'tint' => 'from-emerald-700 via-emerald-600 to-lime-500',
                'intro' => 'Earn on your own schedule delivering Taksh orders in your city. Weekly payouts, fuel support and insurance cover.',
                'perks' => [['wallet', 'Weekly payouts'], ['clock', 'Flexible hours'], ['shield-check', 'Accident cover']],
                'route' => 'support.delivery.store', 'submit' => 'Submit Application',
                'fields' => [
                    $f('name', 'Full name', 'text', ['autofill' => 'name']), $f('phone', 'Mobile number', 'tel', ['autofill' => 'mobile'] + $phone),
                    $f('email', 'Email (optional)', 'email', ['autofill' => 'email']), $f('vehicle_type', 'Vehicle', 'select', ['options' => DeliveryBoyJoinRequest::VEHICLE_TYPES]),
                    $f('city', 'City'), $f('pincode', 'Pincode', 'text', ['maxlength' => 6, 'inputmode' => 'numeric']),
                    $f('address', 'Address (optional)', 'text', ['wide' => true, 'maxlength' => 500]),
                    $f('description', 'Anything else? (optional)', 'textarea', ['wide' => true, 'maxlength' => 2000]),
                ],
            ],
            'vendor' => [
                'title' => 'Become a Vendor', 'emoji' => '🏪', 'tint' => 'from-purple-700 via-purple-600 to-fuchsia-500',
                'intro' => 'Sell your products to thousands of Taksh customers. List items, manage orders and get paid directly to your bank.',
                'perks' => [['store', 'Free store setup'], ['trending-up', 'More customers'], ['landmark', 'Direct payouts']],
                'route' => 'support.vendor.store', 'submit' => 'Register as Vendor',
                'fields' => [
                    $f('name', 'Your name', 'text', ['autofill' => 'name']), $f('phone', 'Mobile number', 'tel', ['autofill' => 'mobile'] + $phone),
                    $f('business_name', 'Business / shop name'), $f('email', 'Email (optional)', 'email', ['autofill' => 'email']),
                    $f('business_category', 'Main category', 'select', ['options' => $categories ?: ['Groceries', 'Fresh produce', 'Snacks & sweets', 'Electronics', 'Home & decor', 'Other']]),
                    $f('city', 'City'), $f('pincode', 'Pincode (optional)', 'text', ['maxlength' => 6, 'inputmode' => 'numeric']),
                    $f('address', 'Shop address (optional)', 'text', ['maxlength' => 500]),
                    $f('description', 'Tell us about your products (optional)', 'textarea', ['wide' => true, 'maxlength' => 2000]),
                ],
            ],
            'devrequest' => [
                'title' => 'Development Request', 'emoji' => '💻', 'tint' => 'from-sky-700 via-sky-600 to-cyan-500',
                'intro' => 'Need a mobile app or website for your business? Share your idea and the Taksh tech team will get back with a plan and quote.',
                'perks' => [['smartphone', 'Mobile apps'], ['globe', 'Websites'], ['headphones', 'Ongoing support']],
                'route' => 'support.development.store', 'submit' => 'Send Request',
                'success' => 'Request sent! Our tech team will contact you within 2 working days.',
                'fields' => [
                    $f('name', 'Your name', 'text', ['autofill' => 'name']), $f('phone', 'Mobile number', 'tel', ['autofill' => 'mobile'] + $phone), $f('email', 'Email', 'email', ['autofill' => 'email']),
                    $f('kind', 'What do you need?', 'select', ['options' => self::KINDS]), $f('budget', 'Budget (approx.)', 'select', ['options' => self::BUDGETS]),
                    $f('timeline', 'Timeline', 'select', ['options' => self::TIMELINES]), $f('details', 'Describe your requirement', 'textarea', ['wide' => true]),
                ],
            ],
        ][$key] ?? null;
    }
}
