# Changelog

## 4.0.4 - 2026-12-28

### Fixed
- Fixed checkout failing when the gateway's payment type is set to Purchase. Successful payments are now recorded as purchases and mark the order as paid.
- Fixed capturing a payment always failing for gateways set to Authorize Only. Zip has already taken the payment for these orders, so capturing records it and marks the order as paid without charging the customer again.
- Fixed refunds always failing.
- Fixed an error at checkout when the billing or shipping address has no state.

## 4.0.3 - 2026-11-05

### Fixed
- Fixed the API Key instructions not being translatable.

## 4.0.2 - 2026-10-15

### Changed
- Updated Craft API usage to avoid deprecated calls.

## 4.0.1 - 2026-09-14

### Changed
- Align documentation filenames with page titles and update internal links.
- Updated documentation for clearer, more consistent guidance.

## 4.0.0 - 2024-05-27

### Changed
- Now requires PHP `8.2.0+`.
- Now requires Craft `5.0.0+`.
- Now requires Craft Commerce `5.0.0+`.
- Translations are now under the `commerce-zip-pay` category.

## 3.0.1 - 2023-09-19

### Changed
- New plugin icon.

## 3.0.0 - 2022-10-14

### Changed
- Now requires PHP `8.0.2+`.
- Now requires Craft `4.0.0+`.
- Now requires Commerce `4.0.0+`.

## 2.0.2 - 2021-10-11

### Added
- Add support for `craftcms/commerce-omnipay ^3.0.0`.

## 2.0.1 - 2020-09-09

### Fixed
- Add support for discounts, split across line items. Zip cannot support negative line items.

## 2.0.0 - 2020-09-02

### Added
- Add support for Commerce 3.0+ and Craft 3+.

## 1.0.0 - 2019-04-21

- Initial release.
