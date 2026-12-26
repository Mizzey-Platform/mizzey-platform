<?php

/**
 * Plugin Name:       Mizzey Site
 * Description:       Application code for the Mizzey website (a Corex client site).
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.3
 * Author:            Mizzey
 * License:           GPL-2.0-or-later
 * Text Domain:       mizzey-site
 *
 * @package MizzeySite
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

// Mizzey site app code lives here under the MizzeySite\ namespace. Never edit the
// Corex framework. Register the service provider with Corex's container on boot.

require_once __DIR__ . '/src/I18n/Localisation.php';
require_once __DIR__ . '/src/StoreWords/StringScanner.php';
require_once __DIR__ . '/src/StoreWords/WordsList.php';
require_once __DIR__ . '/src/StoreWords/WordsRules.php';
require_once __DIR__ . '/src/StoreWords/StoreWords.php';
require_once __DIR__ . '/src/StoreWords/WpmlOverlap.php';
require_once __DIR__ . '/src/StoreWords/StoreWordsScreen.php';
require_once __DIR__ . '/src/I18n/AdminEnglish.php';
require_once __DIR__ . '/src/I18n/WpmlConfigSync.php';
require_once __DIR__ . '/src/I18n/SectionPages.php';
require_once __DIR__ . '/src/I18n/LanguagesCheck.php';
require_once __DIR__ . '/src/I18n/LanguagesCheckScreen.php';
require_once __DIR__ . '/src/I18n/WcmlSettingsDefaults.php';
require_once __DIR__ . '/src/I18n/ProductTranslationJob.php';
require_once __DIR__ . '/src/I18n/WpmlProductSaveHook.php';
require_once __DIR__ . '/src/I18n/RewriteRoot.php';
require_once __DIR__ . '/src/I18n/CurrencyFormat.php';
require_once __DIR__ . '/src/Storefront/AssetVersions.php';
require_once __DIR__ . '/src/I18n/LanguagePreference.php';
require_once __DIR__ . '/src/Storefront/CategoryImage.php';
require_once __DIR__ . '/src/Storefront/HeaderData.php';
require_once __DIR__ . '/src/Storefront/HeaderMenu.php';
require_once __DIR__ . '/src/Storefront/SiteLogo.php';
require_once __DIR__ . '/src/Storefront/TermAccess.php';
require_once __DIR__ . '/src/Storefront/ProductPage.php';
require_once __DIR__ . '/src/Storefront/HomeSections.php';
require_once __DIR__ . '/src/Blocks/TrustSignals.php';
require_once __DIR__ . '/src/Blocks/Section.php';
require_once __DIR__ . '/src/Blocks/Hero.php';
require_once __DIR__ . '/src/Blocks/ProductSections.php';
require_once __DIR__ . '/src/Blocks/TermSections.php';
require_once __DIR__ . '/src/Blocks/SignupLetter.php';
require_once __DIR__ . '/src/Blocks/Banners.php';
require_once __DIR__ . '/src/Blocks/SectionLibrary.php';
require_once __DIR__ . '/src/Stock/CardStock.php';
require_once __DIR__ . '/src/Storefront/ProductCard.php';
require_once __DIR__ . '/src/Storefront/ProductRail.php';
require_once __DIR__ . '/src/Storefront/ProductBuy.php';
require_once __DIR__ . '/src/Storefront/ProductReviews.php';
require_once __DIR__ . '/src/Storefront/quick-look/popup.php';
require_once __DIR__ . '/src/Storefront/ProductQuickLook.php';
require_once __DIR__ . '/src/Storefront/ProductDetails.php';
require_once __DIR__ . '/src/Catalogue/AttributeSwatch.php';
require_once __DIR__ . '/src/Storefront/Listing.php';
require_once __DIR__ . '/src/Storefront/TermPages.php';
require_once __DIR__ . '/src/Storefront/NotFound.php';
// The brands index (slice 7), a recorded gift, not a register row (D-20 B8, D-40).
require_once __DIR__ . '/src/Storefront/BrandsIndex.php';
require_once __DIR__ . '/src/Shipping/DeliveryDates.php';
require_once __DIR__ . '/src/Storefront/DefaultSorting.php';
require_once __DIR__ . '/src/Search/Normalise.php';
require_once __DIR__ . '/src/Search/Synonyms.php';
require_once __DIR__ . '/src/Search/SearchText.php';
require_once __DIR__ . '/src/Search/SearchIndex.php';
require_once __DIR__ . '/src/Search/ProductSearch.php';
require_once __DIR__ . '/src/Search/SynonymAdditions.php';
require_once __DIR__ . '/src/Search/Completions.php';
require_once __DIR__ . '/src/Search/PopularSearches.php';
require_once __DIR__ . '/src/Storefront/SearchSuggestions.php';
require_once __DIR__ . '/src/Storefront/ContactLinks.php';
require_once __DIR__ . '/src/Storefront/Promotions.php';
require_once __DIR__ . '/src/Storefront/PromoStrip.php';
require_once __DIR__ . '/src/Storefront/PictureTurn.php';
require_once __DIR__ . '/src/Storefront/PromoPlaces.php';
require_once __DIR__ . '/src/Storefront/TermContent.php';
require_once __DIR__ . '/src/Storefront/Preview.php';
require_once __DIR__ . '/src/Storefront/ManualOrder.php';
require_once __DIR__ . '/src/Storefront/ProductOrderBox.php';
require_once __DIR__ . '/src/Storefront/PromotionList.php';
require_once __DIR__ . '/src/Catalogue/AttributeFilter.php';
require_once __DIR__ . '/src/I18n/LanguageSetup.php';
require_once __DIR__ . '/src/I18n/Cli/LanguagesCommand.php';
require_once __DIR__ . '/src/Catalogue/Collections.php';
require_once __DIR__ . '/src/Catalogue/Brands.php';
require_once __DIR__ . '/src/Catalogue/CostTranslationSync.php';
require_once __DIR__ . '/src/Catalogue/TranslationSync.php';
require_once __DIR__ . '/src/Seo/ArchiveCanonical.php';
require_once __DIR__ . '/src/Seo/PlainText.php';
require_once __DIR__ . '/src/Seo/MetaDescription.php';
require_once __DIR__ . '/src/Seo/SitemapLanguages.php';
require_once __DIR__ . '/src/Seo/SeoFields.php';
require_once __DIR__ . '/src/Seo/Redirects.php';
require_once __DIR__ . '/src/Seo/SearchSettings.php';
require_once __DIR__ . '/src/Marketing/TagManager.php';
require_once __DIR__ . '/src/Marketing/ConsentBanner.php';
require_once __DIR__ . '/src/Marketing/ProductFeed.php';
require_once __DIR__ . '/src/Marketing/Events.php';
require_once __DIR__ . '/src/Signups/SignupStoreError.php';
require_once __DIR__ . '/src/Signups/SignupStore.php';
require_once __DIR__ . '/src/Security/WindowCounter.php';
require_once __DIR__ . '/src/Signups/SignupService.php';
require_once __DIR__ . '/src/Signups/SignupRoutes.php';
require_once __DIR__ . '/src/Signups/LeavePage.php';
require_once __DIR__ . '/src/Signups/Welcome.php';
require_once __DIR__ . '/src/Signups/SignupScreen.php';
require_once __DIR__ . '/src/Signups/SignupPrivacy.php';
require_once __DIR__ . '/src/Signups/SignupData.php';
require_once __DIR__ . '/src/Reporting/PhysicalItems.php';
require_once __DIR__ . '/src/Reporting/StockReport.php';
require_once __DIR__ . '/src/Reporting/SalesReport.php';
require_once __DIR__ . '/src/Reporting/StoreDashboard.php';
require_once __DIR__ . '/src/Security/Disclosure.php';
require_once __DIR__ . '/src/Security/XmlRpc.php';
require_once __DIR__ . '/src/Security/AccountDiscovery.php';
require_once __DIR__ . '/src/Security/ApplicationPasswords.php';
require_once __DIR__ . '/src/Security/SignInMessages.php';
require_once __DIR__ . '/src/Security/RecoveryLimiter.php';
require_once __DIR__ . '/src/Security/CommentSurface.php';
require_once __DIR__ . '/src/Security/TwoFactor.php';
require_once __DIR__ . '/src/Security/TwoFactorIssuer.php';
require_once __DIR__ . '/src/Security/StaffDoor.php';
require_once __DIR__ . '/src/Security/PrivateDoor.php';
require_once __DIR__ . '/src/Security/StaffChallenge.php';
require_once __DIR__ . '/src/Security/StaffReset.php';
require_once __DIR__ . '/src/Security/SignupCheck.php';
require_once __DIR__ . '/src/Security/SignupOfferRender.php';
require_once __DIR__ . '/src/Security/SignupRestCallback.php';
require_once __DIR__ . '/src/Security/SignupRoutes.php';
require_once __DIR__ . '/src/Security/BaselineReport.php';
require_once __DIR__ . '/src/Security/Cli/SecurityCommand.php';
require_once __DIR__ . '/src/Security/Security.php';
require_once __DIR__ . '/src/Security/StaffActivityLog.php';
require_once __DIR__ . '/src/Security/StaffActivityScreen.php';
require_once __DIR__ . '/src/Security/Monitoring.php';
require_once __DIR__ . '/src/Security/VisitorAddress.php';
require_once __DIR__ . '/src/Security/Limit.php';
require_once __DIR__ . '/src/Security/LimitVerdict.php';
require_once __DIR__ . '/src/Security/LimitSettings.php';
require_once __DIR__ . '/src/Security/RefusalLog.php';
require_once __DIR__ . '/src/Security/Limiter.php';
require_once __DIR__ . '/src/Security/TooManyRequests.php';
require_once __DIR__ . '/src/Security/LimitsScreen.php';
require_once __DIR__ . '/src/Security/RequestCounts.php';
require_once __DIR__ . '/src/Security/RequestLimits.php';
require_once __DIR__ . '/src/Security/CatalogueLimit.php';
require_once __DIR__ . '/src/Security/InputLengths.php';
require_once __DIR__ . '/src/Security/TurnstileSettings.php';
require_once __DIR__ . '/src/Security/Turnstile.php';
require_once __DIR__ . '/src/Security/SignInNetwork.php';
require_once __DIR__ . '/src/Security/EmailCap.php';
require_once __DIR__ . '/src/Security/ReservedUsernames.php';
register_deactivation_hook(__FILE__, [MizzeySite\Security\RefusalLog::class, 'unschedule']);
require_once __DIR__ . '/src/Security/SecurityAlerts.php';
require_once __DIR__ . '/src/Security/RefusalBurst.php';
require_once __DIR__ . '/src/Security/SecuritySummary.php';
register_deactivation_hook(__FILE__, [MizzeySite\Security\SecuritySummary::class, 'unschedule']);
require_once __DIR__ . '/src/Security/OrderLimits.php';
require_once __DIR__ . '/src/Security/OrderLimitsPanel.php';
require_once __DIR__ . '/src/Security/OrderLimitsPrivacy.php';
require_once __DIR__ . '/src/Security/SiteCredit.php';
require_once __DIR__ . '/src/Security/ConsoleNotice.php';
require_once __DIR__ . '/src/Assistant/Words.php';
require_once __DIR__ . '/src/Assistant/Tables.php';
require_once __DIR__ . '/src/Assistant/Keys.php';
require_once __DIR__ . '/src/Assistant/Record.php';
require_once __DIR__ . '/src/Assistant/Task.php';
require_once __DIR__ . '/src/Assistant/Task/WhatCanYouDo.php';
require_once __DIR__ . '/src/Assistant/CustomerText.php';
require_once __DIR__ . '/src/Assistant/OrdersOpened.php';
require_once __DIR__ . '/src/Assistant/OrderView.php';
require_once __DIR__ . '/src/Assistant/Task/FindOrders.php';
require_once __DIR__ . '/src/Assistant/Task/ShowOrder.php';
require_once __DIR__ . '/src/Assistant/Task/OrdersNeedingAction.php';
require_once __DIR__ . '/src/Assistant/Tasks.php';
require_once __DIR__ . '/src/Assistant/Runner.php';
require_once __DIR__ . '/src/Assistant/Endpoint.php';
require_once __DIR__ . '/src/Assistant/Cli/AssistantCommand.php';
register_deactivation_hook(__FILE__, [MizzeySite\Assistant\Tables::class, 'unschedule']);
require_once __DIR__ . '/src/Catalogue/Import/CatalogueWriteRefused.php';
require_once __DIR__ . '/src/Catalogue/Import/CatalogueWriteGuard.php';
require_once __DIR__ . '/src/Catalogue/Import/ExportReader.php';
require_once __DIR__ . '/src/Catalogue/Import/Workbook.php';
require_once __DIR__ . '/src/Catalogue/StoreAttributes.php';
require_once __DIR__ . '/src/Catalogue/Import/LoadRules.php';
require_once __DIR__ . '/src/Catalogue/Import/Mapping.php';
require_once __DIR__ . '/src/Catalogue/Import/HeaderCheck.php';
require_once __DIR__ . '/src/Catalogue/Import/RowInterpreter.php';
require_once __DIR__ . '/src/Catalogue/Import/SkuIndex.php';
require_once __DIR__ . '/src/Catalogue/Import/ValidationPass.php';
require_once __DIR__ . '/src/Catalogue/Import/ReportWriter.php';
require_once __DIR__ . '/src/Catalogue/Import/ImportRunRecorder.php';
require_once __DIR__ . '/src/Catalogue/Import/FileImportRunRecorder.php';
require_once __DIR__ . '/src/Catalogue/Import/ImportRunLog.php';
require_once __DIR__ . '/src/Catalogue/Import/CatalogueLoad.php';
require_once __DIR__ . '/src/Catalogue/Import/Cli/CatalogueCommand.php';
require_once __DIR__ . '/src/Orders/StatusModel.php';
require_once __DIR__ . '/src/Orders/CustomerStatus.php';
require_once __DIR__ . '/src/Orders/StatusRegistry.php';
require_once __DIR__ . '/src/Orders/TransitionGuard.php';
require_once __DIR__ . '/src/Orders/CancellationField.php';
require_once __DIR__ . '/src/Orders/NextSteps.php';
require_once __DIR__ . '/src/Orders/StockPutBack.php';
require_once __DIR__ . '/src/Orders/RefundIntegrity.php';
require_once __DIR__ . '/src/Orders/RefundReference.php';
require_once __DIR__ . '/src/Shipping/Carrier.php';
require_once __DIR__ . '/src/Shipping/BostaCarrier.php';
require_once __DIR__ . '/src/Shipping/CarrierStatus.php';
require_once __DIR__ . '/src/Shipping/CodReconciliation.php';
require_once __DIR__ . '/src/Shipping/BostaQueue.php';
require_once __DIR__ . '/src/Admin/AdminLook.php';
require_once __DIR__ . '/src/Admin/PluginAdminStyles.php';
require_once __DIR__ . '/src/Admin/OrderListTidy.php';
require_once __DIR__ . '/src/Admin/OrderListColumns.php';
require_once __DIR__ . '/src/Admin/StoreSection.php';
require_once __DIR__ . '/src/Admin/StoreFrame.php';
require_once __DIR__ . '/src/Shipping/DeliveryEstimate.php';
require_once __DIR__ . '/src/Roles/RefundCapability.php';
require_once __DIR__ . '/src/Roles/StockSheetCapability.php';
require_once __DIR__ . '/src/Roles/MarketingRole.php';
require_once __DIR__ . '/src/Roles/AssistantCapability.php';
require_once __DIR__ . '/src/Promotions/PromotionSettings.php';
require_once __DIR__ . '/src/Promotions/PromotionRules.php';
require_once __DIR__ . '/src/Promotions/DiscountCap.php';
require_once __DIR__ . '/src/Promotions/AutomaticPromotions.php';
require_once __DIR__ . '/src/Promotions/Combination.php';
require_once __DIR__ . '/src/Promotions/WelcomeDiscount.php';
require_once __DIR__ . '/src/Accounts/VerificationOnRegistration.php';
require_once __DIR__ . '/src/Accounts/MarketingConsent.php';
require_once __DIR__ . '/src/Accounts/CustomerKey.php';
require_once __DIR__ . '/src/Accounts/PhoneWords.php';
require_once __DIR__ . '/src/Accounts/PhoneSignIn.php';
require_once __DIR__ . '/src/Accounts/SignInLink.php';
require_once __DIR__ . '/src/Accounts/GoogleSignIn.php';
require_once __DIR__ . '/src/Accounts/CodeOutcome.php';
require_once __DIR__ . '/src/Accounts/EmailCode.php';
require_once __DIR__ . '/src/Accounts/PendingRegistration.php';
require_once __DIR__ . '/src/Accounts/EmailChange.php';
require_once __DIR__ . '/src/Accounts/RegistrationForm.php';
require_once __DIR__ . '/src/Accounts/PasswordRules.php';
require_once __DIR__ . '/src/Accounts/CompleteProfile.php';
require_once __DIR__ . '/src/Accounts/DisplayName.php';
require_once __DIR__ . '/src/Accounts/PasswordResetForm.php';
require_once __DIR__ . '/src/Accounts/AccountAccess.php';
require_once __DIR__ . '/src/Accounts/TrackOrder.php';
require_once __DIR__ . '/src/Accounts/LinkRequestForm.php';
require_once __DIR__ . '/src/Accounts/CodeStep.php';
require_once __DIR__ . '/src/Accounts/InPlace.php';
require_once __DIR__ . '/src/Accounts/CodeDriver.php';
require_once __DIR__ . '/src/Accounts/RegistrationCodeDriver.php';
require_once __DIR__ . '/src/Accounts/EmailChangeCodeDriver.php';
require_once __DIR__ . '/src/Accounts/Profile.php';
require_once __DIR__ . '/src/Catalogue/CanonicalProduct.php';
require_once __DIR__ . '/src/Catalogue/ProductOriginals.php';
require_once __DIR__ . '/src/Catalogue/ProductFields.php';
require_once __DIR__ . '/src/Catalogue/PriceHistory.php';
require_once __DIR__ . '/src/Catalogue/ImageHandling.php';
require_once __DIR__ . '/src/Stock/StockItem.php';
require_once __DIR__ . '/src/Stock/StockAnswer.php';
require_once __DIR__ . '/src/Stock/StockSourceUnavailable.php';
require_once __DIR__ . '/src/Stock/StockSourceRefused.php';
require_once __DIR__ . '/src/Stock/StockSource.php';
require_once __DIR__ . '/src/Stock/UnconfiguredStockSource.php';
require_once __DIR__ . '/src/Stock/StockIdentity.php';
require_once __DIR__ . '/src/Stock/StockGateway.php';
require_once __DIR__ . '/src/Reviews/RatingFigures.php';
require_once __DIR__ . '/src/Reviews/ReviewEligibility.php';
require_once __DIR__ . '/src/Reviews/ReviewModeration.php';
require_once __DIR__ . '/src/Reviews/StoredOrderMeta.php';
require_once __DIR__ . '/src/Reviews/ReviewInvitation.php';
require_once __DIR__ . '/src/SecondRelease/ReleaseSwitch.php';
require_once __DIR__ . '/src/SecondRelease/Reorder.php';
require_once __DIR__ . '/src/SecondRelease/PrivacyRequests.php';
require_once __DIR__ . '/src/SecondRelease/NotificationPreferences.php';
require_once __DIR__ . '/src/SecondRelease/CustomerMetrics.php';
require_once __DIR__ . '/src/Reviews/ReviewPhotos.php';
require_once __DIR__ . '/src/Stock/FixtureStockSource.php';
require_once __DIR__ . '/src/Stock/StockMode.php';
require_once __DIR__ . '/src/Stock/StoreStockSource.php';
require_once __DIR__ . '/src/Stock/StockAlerts.php';
require_once __DIR__ . '/src/Stock/Erp/ErpChange.php';
require_once __DIR__ . '/src/Stock/Erp/ErpAnswer.php';
require_once __DIR__ . '/src/Stock/Erp/ErpSnapshot.php';
require_once __DIR__ . '/src/Stock/Erp/ErpAdapter.php';
require_once __DIR__ . '/src/Stock/Erp/ErpQueue.php';
require_once __DIR__ . '/src/Stock/Erp/OutgoingPlan.php';
require_once __DIR__ . '/src/Stock/Erp/ErpSender.php';
require_once __DIR__ . '/src/Stock/Erp/StandInErp.php';
require_once __DIR__ . '/src/Stock/Erp/HttpErpAdapter.php';
require_once __DIR__ . '/src/Stock/Erp/ErpKey.php';
require_once __DIR__ . '/src/Stock/Erp/ErpOutbox.php';
require_once __DIR__ . '/src/Stock/Erp/ErpComparison.php';
require_once __DIR__ . '/src/Stock/Erp/ErpExchange.php';
require_once __DIR__ . '/src/Stock/Erp/ErpAlert.php';
require_once __DIR__ . '/src/Stock/Erp/ErpSettings.php';
require_once __DIR__ . '/src/Stock/RoutedStockSource.php';
require_once __DIR__ . '/src/Stock/StockSourceAdmin.php';
require_once __DIR__ . '/src/Stock/StockFeedRoute.php';
require_once __DIR__ . '/src/Stock/LocalStockWriters.php';
require_once __DIR__ . '/src/Stock/StockWriteGuard.php';
require_once __DIR__ . '/src/Stock/StockFigures.php';
require_once __DIR__ . '/src/Stock/Sheet/SheetFile.php';
require_once __DIR__ . '/src/Stock/Sheet/SheetItems.php';
require_once __DIR__ . '/src/Stock/Sheet/SheetRows.php';
require_once __DIR__ . '/src/Stock/Sheet/SheetApply.php';
require_once __DIR__ . '/src/Stock/Sheet/StockSheetScreen.php';
require_once __DIR__ . '/src/Cart/CartLimits.php';
require_once __DIR__ . '/src/Cart/CartChanges.php';
require_once __DIR__ . '/src/Cart/RemovedLines.php';
require_once __DIR__ . '/src/Cart/CartAttention.php';
require_once __DIR__ . '/src/Cart/CartStock.php';
require_once __DIR__ . '/src/Cart/AddToCartStock.php';
require_once __DIR__ . '/src/Cart/CartLines.php';
require_once __DIR__ . '/src/Cart/BuyNow.php';
require_once __DIR__ . '/src/Cart/CartMerge.php';
require_once __DIR__ . '/src/Cart/GuestCartRetention.php';
require_once __DIR__ . '/src/Cart/FreeShippingProgress.php';
require_once __DIR__ . '/src/Cart/CartSuggestions.php';
require_once __DIR__ . '/src/Cart/PopularNow.php';
require_once __DIR__ . '/src/Cart/SavedStore.php';
register_deactivation_hook(__FILE__, [\MizzeySite\Cart\SavedStore::class, 'deactivate']);
require_once __DIR__ . '/src/Cart/SavedForLater.php';
require_once __DIR__ . '/src/Cart/SavedRoutes.php';
require_once __DIR__ . '/src/Checkout/EgyptianAddress.php';
require_once __DIR__ . '/src/Checkout/OrderStock.php';
require_once __DIR__ . '/src/Checkout/CheckoutOnce.php';
require_once __DIR__ . '/src/Checkout/CheckoutAddress.php';
require_once __DIR__ . '/src/Checkout/OrderWords.php';
require_once __DIR__ . '/src/Checkout/OrderedOptions.php';
require_once __DIR__ . '/src/Checkout/CheckoutShipping.php';
require_once __DIR__ . '/src/Checkout/ReviewMark.php';
require_once __DIR__ . '/src/Checkout/CheckoutPayment.php';
require_once __DIR__ . '/src/Checkout/OrderReceived.php';
require_once __DIR__ . '/src/Wishlist/GuestCookie.php';
require_once __DIR__ . '/src/Wishlist/Wishlist.php';
require_once __DIR__ . '/src/Wishlist/RecentlyViewed.php';
require_once __DIR__ . '/src/Wishlist/WishlistRoutes.php';
require_once __DIR__ . '/src/Wishlist/WishlistPage.php';
require_once __DIR__ . '/src/Performance/RedisFailure.php';
require_once __DIR__ . '/src/Performance/RedisSettings.php';
require_once __DIR__ . '/src/Performance/RedisLink.php';
require_once __DIR__ . '/src/Performance/PageCacheRequest.php';
require_once __DIR__ . '/src/Performance/PageCache.php';
require_once __DIR__ . '/src/Performance/PageCachePurge.php';
require_once __DIR__ . '/src/Emails/OrderLanguage.php';
require_once __DIR__ . '/src/Emails/SafeSend.php';
require_once __DIR__ . '/src/Emails/HeldOffEmails.php';
require_once __DIR__ . '/src/Emails/SavedSubject.php';
require_once __DIR__ . '/src/Emails/NoticeAddresses.php';
require_once __DIR__ . '/src/Emails/OrderSubjects.php';
require_once __DIR__ . '/src/Emails/LanguageWords.php';
require_once __DIR__ . '/src/Emails/Shipped.php';
require_once __DIR__ . '/src/Emails/Transport.php';
require_once __DIR__ . '/src/Emails/Layout.php';
require_once __DIR__ . '/src/Emails/CodeMail.php';
require_once __DIR__ . '/src/Emails/OrderConfirmed.php';
require_once __DIR__ . '/src/Emails/OrderUpdates.php';
require_once __DIR__ . '/src/Emails/OrderNote.php';
require_once __DIR__ . '/src/Emails/OrderDetails.php';
require_once __DIR__ . '/src/Emails/AccountLetters.php';
require_once __DIR__ . '/src/Emails/AccountWelcome.php';
require_once __DIR__ . '/src/Emails/LetterMail.php';
require_once __DIR__ . '/src/Emails/StaffWords.php';
require_once __DIR__ . '/src/Emails/StaffMail.php';
require_once __DIR__ . '/src/Emails/StaffNotices.php';
require_once __DIR__ . '/src/Address/DirectorySource.php';
require_once __DIR__ . '/src/Address/BostaZoningSource.php';
require_once __DIR__ . '/src/Address/SeedSource.php';
require_once __DIR__ . '/src/Address/AddressDirectory.php';
require_once __DIR__ . '/src/Address/AddressDirectoryAdmin.php';
require_once __DIR__ . '/src/Address/CourierAddress.php';
require_once __DIR__ . '/src/Account/AddressBook.php';
require_once __DIR__ . '/src/Account/AddressForm.php';
require_once __DIR__ . '/src/Account/AccountPages.php';
require_once __DIR__ . '/src/Account/CustomerRecords.php';
require_once __DIR__ . '/src/Invoices/InvoiceSettings.php';
require_once __DIR__ . '/src/Invoices/InvoiceNumber.php';
require_once __DIR__ . '/src/Invoices/InvoiceReceipt.php';
require_once __DIR__ . '/src/Invoices/InvoiceLayout.php';
require_once __DIR__ . '/src/Invoices/InvoiceDocument.php';
require_once __DIR__ . '/src/Invoices/InvoicePdf.php';
require_once __DIR__ . '/src/Invoices/InvoiceRoutes.php';
require_once __DIR__ . '/src/Orders/PackingSlip.php';
require_once __DIR__ . '/src/Orders/ShipmentBox.php';
require_once __DIR__ . '/src/Orders/OrderFilters.php';
require_once __DIR__ . '/src/Payments/PaymentEvent.php';
require_once __DIR__ . '/src/Payments/CallbackResult.php';
require_once __DIR__ . '/src/Payments/RefundResult.php';
require_once __DIR__ . '/src/Payments/PaymentProvider.php';
require_once __DIR__ . '/src/Payments/PaymentRecord.php';
require_once __DIR__ . '/src/Payments/RefundLedger.php';
require_once __DIR__ . '/src/Payments/PaymentGate.php';
require_once __DIR__ . '/src/Payments/PayTabs/PayTabsProvider.php';
require_once __DIR__ . '/src/Payments/PayTabs/PayTabsCheckout.php';

// The site text domain, for this plugin and for the theme. Nothing else loads it: Corex loads only its own
// `corex` domain. See specs/002-bilingual-platform-baseline (NFR-04a).
MizzeySite\I18n\Localisation::register();
// Before any other part translates anything: the staff's own words (SSC-01).
MizzeySite\StoreWords\StoreWords::register();
MizzeySite\StoreWords\StoreWordsScreen::register();
// The administration in English for every staff member: ADM-159, specs/037-everyday-admin.
MizzeySite\I18n\AdminEnglish::register();
// The site's wpml-config.xml applied as soon as it changes: specs/036-product-management.
MizzeySite\I18n\WpmlConfigSync::register();
// A page built from sections is edited in each language, and neither writes over the other: specs/066.
MizzeySite\I18n\SectionPages::register();
// What is missing in one of the two languages, on one staff screen: specs/066.
MizzeySite\I18n\LanguagesCheckScreen::register();
// WooCommerce Multilingual's own setting defaults where the stored settings lack them: specs/048-clean-log.
MizzeySite\I18n\WcmlSettingsDefaults::register();
// WPML 4.9.7's product-save handler logs deprecations and does nothing: specs/048-clean-log.
MizzeySite\I18n\WpmlProductSaveHook::register();
// .htaccess names the site's root, never a language's: specs/034-sales-report.
MizzeySite\I18n\RewriteRoot::register();
// Prices on Arabic pages: the amount, then the Arabic symbol (NFR-04b): specs/032-image-handling.
MizzeySite\I18n\CurrencyFormat::register();
MizzeySite\Storefront\AssetVersions::register();
// The chosen language is kept and followed: on the device (NAV-02) and on the account (D-31). specs/052.
MizzeySite\I18n\LanguagePreference::register();

// What the header and its navigation show, as data for the designed header: specs/054-header-navigation.
MizzeySite\Storefront\HeaderData::register();
// The header's menu links from the Site Editor's navigation menu, and its "Offer" link style: specs/066, slice 2.
MizzeySite\Storefront\HeaderMenu::register();
// The site logo set from the header's settings: specs/066, slice 2.
MizzeySite\Storefront\SiteLogo::register();

// What the product page states beside the product (saving, Buy Now, delivery, returns, authenticity, share): specs/055.
MizzeySite\Storefront\ProductPage::register();

// What the home page's sections draw from (badges as a taxonomy, terms on the home page): specs/056-home-sections.
MizzeySite\Storefront\HomeSections::register();

// The section library: complete sections staff place on the front page, each language its own (G11): specs/066.
MizzeySite\Blocks\SectionLibrary::register();

// The product card and the rail that carries cards (PLP-01 to PLP-05, MER-01, MER-07, REV-04): specs/066, slice 4.
MizzeySite\Storefront\ProductCard::register();
MizzeySite\Reviews\RatingFigures::register();
MizzeySite\Catalogue\ProductOriginals::register();

// The product page's gallery and buying area (PDP-01 to PDP-11, PDP-14 to PDP-16, PDP-21, PDP-22): specs/066, slice 9.
MizzeySite\Storefront\ProductBuy::register();
// The lower product page: details, specifications, reviews with their photos, related and recently viewed (PDP-12, PDP-13,
// PDP-17 to PDP-19, REV-04): specs/066, slice 10.
MizzeySite\Storefront\ProductDetails::register();
// Quick Look on the product cards: D-26, a recorded gift, not a register row. This line is all that turns it on.
MizzeySite\Storefront\ProductQuickLook::register();
// The swatch colour staff give an attribute's value, which the product page shows (PDP-05): specs/066, slice 9.
MizzeySite\Catalogue\AttributeSwatch::register();
// The category listing's data over WooCommerce's product query, its drawer count and its filters without JavaScript:
// specs/066, slice 6 (PLP-06 to PLP-22, SSC-04).
MizzeySite\Storefront\Listing::register();
MizzeySite\Storefront\TermPages::register();
MizzeySite\Storefront\BrandsIndex::register();
// The delivery estimate as dates on the product page, counted in Cairo time (PDP-14): specs/066, slice 9.
MizzeySite\Shipping\DeliveryDates::register();
// The order of the lists before the shopper sorts, in WooCommerce > Settings > Products (specs/066).
MizzeySite\Storefront\DefaultSorting::register();

// The store's own product search, its index, its synonym list and its term log: specs/058-search.
MizzeySite\Search\Synonyms::register();
MizzeySite\Search\SynonymAdditions::register();
MizzeySite\Search\SearchIndex::register();
MizzeySite\Search\ProductSearch::register();
// The suggestion panel's prices as the store prints them, beside specs/058's suggestions: specs/066, slice 8 (SRCH-03).
MizzeySite\Storefront\SearchSuggestions::register();

// What an address with nothing behind it answers: specs/066. The page itself is the theme's.
MizzeySite\Storefront\NotFound::register();

// The WhatsApp click-to-chat link from the store's number: specs/059-whatsapp-contact.
MizzeySite\Storefront\ContactLinks::register();

// Promotional banners and each category's, brand's and collection's page content: specs/060-store-content.
MizzeySite\Storefront\Promotions::register();
MizzeySite\Storefront\PictureTurn::register();
// Their strip and where it stands: specs/066, slice 7 (SSC-09).
MizzeySite\Storefront\PromoPlaces::register();
MizzeySite\Storefront\TermContent::register();
// Preview on the screens WordPress has none for (SSC-13): specs/066.
MizzeySite\Storefront\Preview::register();

// Manual product ordering within each category and collection: specs/061-manual-order.
MizzeySite\Storefront\ManualOrder::register();
MizzeySite\Storefront\ProductOrderBox::register();
MizzeySite\Storefront\PromotionList::register();
MizzeySite\Catalogue\AttributeFilter::register();

// Every store attribute translatable, so the Arabic store shows each value's Arabic term: specs/053.
MizzeySite\Catalogue\StoreAttributes::register();

// Product cost must stay equal across a product's language versions, including when the cost is changed by code
// rather than through wp-admin. See the class for the reason and specs/001-product-cost-capture for the evidence.
add_action('plugins_loaded', [MizzeySite\Catalogue\CostTranslationSync::class, 'register'], 20);
MizzeySite\Catalogue\CanonicalProduct::register();
// The same for price and every other field WPML copies, after a save by code: specs/036, specs/046 (#247).
MizzeySite\Catalogue\TranslationSync::register();

// The collection taxonomy, which gives IA-04 and IA-35 their archive route. The register settles the model:
// ADM-57 makes manually curated collections P1, ADM-58 defers rules-based membership to P2.
MizzeySite\Catalogue\Collections::register();

// IA-05: the brand archive's address word is `brand` in every language. WooCommerce's default is a translatable
// string, which gave an Arabic request links that no routing rule answered.
MizzeySite\Catalogue\Brands::register();

// NFR-03's three measured output gaps. Each emits only, through a documented filter, with no storage of its own,
// so MKT-12, MKT-15, ADM-41 and SSC-27 can override it later without this code changing.
// See specs/003-information-architecture-urls.
MizzeySite\Seo\ArchiveCanonical::register();
MizzeySite\Seo\PlainText::register();
MizzeySite\Seo\MetaDescription::register();
MizzeySite\Seo\SitemapLanguages::register();

// The search engine controls staff use: MKT-12 to MKT-17. See specs/038-seo-controls.
MizzeySite\Seo\SeoFields::register();
MizzeySite\Seo\Redirects::register();
MizzeySite\Seo\SearchSettings::register();
MizzeySite\Marketing\TagManager::register();
MizzeySite\Marketing\ConsentBanner::register();
MizzeySite\Marketing\ProductFeed::register();
MizzeySite\Marketing\Events::register();
// The home page's sign-up: one small record, its welcome email, leaving, and a read-only list (HOME-09; DECISIONS A10,
// ruled 25 November 2026). See specs/066-stage-2-shop-front, slice 5.
MizzeySite\Signups\SignupStore::register();
MizzeySite\Signups\SignupRoutes::register();
MizzeySite\Signups\Welcome::register();
MizzeySite\Signups\SignupScreen::register();
MizzeySite\Signups\SignupPrivacy::register();
MizzeySite\Signups\SignupData::register();

// RPT-10: the standard stock report lists one line per physical item, whichever language its records are in and
// whichever language the operator's session is in. Confined to that report's own query.
// See specs/004-inventory-report-one-item-once.
MizzeySite\Reporting\StockReport::register();

// The store at a glance on the dashboard: ADM-01 to ADM-15. See specs/035-admin-dashboard.
MizzeySite\Reporting\StoreDashboard::register();

// The site-level security baseline: NFR-05, specs/007-security-baseline.
MizzeySite\Security\Security::register();
MizzeySite\Security\StaffActivityLog::register();

// NFR-02: heavy uploads refused, every generated size written as WebP. See specs/032-image-handling.
MizzeySite\Catalogue\ImageHandling::register();

// Product fields WooCommerce lacks, and the price history: #276. See specs/036-product-management.
MizzeySite\Catalogue\ProductFields::register();
MizzeySite\Catalogue\PriceHistory::register();
MizzeySite\Catalogue\Import\CatalogueLoad::register();

// Errors and failed scheduled actions logged and raised: NFR-10. See specs/039-observability.
MizzeySite\Security\Monitoring::register();
MizzeySite\Security\ConsoleNotice::register();
MizzeySite\Security\SiteCredit::register();

// The contracted order status model: the statuses, the allowed moves, the first entry into each status and the
// cancellation reason. ORD-01 to ORD-14, ADM-86, ADM-87, specs/010-order-status-model.
MizzeySite\Orders\StatusRegistry::register();
MizzeySite\Orders\TransitionGuard::register();

// Refunding is a capability of its own (ROLE-07, ROLE-08; D-10, D-11 item 7). See specs/013-launch-roles.
MizzeySite\Roles\RefundCapability::register();
MizzeySite\Roles\StockSheetCapability::register();
MizzeySite\Roles\MarketingRole::register();
// D-30 (specs/065): the assistant connection for the staff, off until it is switched on.
MizzeySite\Assistant\Tables::register();
MizzeySite\Roles\AssistantCapability::register();
MizzeySite\Assistant\Endpoint::register();
// The cart: stock through the adapter, the guest cart merge and window, free shipping progress, suggestions (#306). See specs/018-cart.
MizzeySite\Stock\FixtureStockSource::register();
// The store's own stock beside the ERP's, switchable per product, and the route that feeds it: D-28, specs/049.
MizzeySite\Stock\StoreStockSource::register();
MizzeySite\Stock\StockAlerts::register();
MizzeySite\Stock\Erp\ErpExchange::register();
MizzeySite\Stock\Erp\ErpSettings::register();
MizzeySite\Stock\RoutedStockSource::register();
MizzeySite\Stock\StockSourceAdmin::register();
MizzeySite\Stock\StockFeedRoute::register();
MizzeySite\Stock\LocalStockWriters::register();
MizzeySite\Stock\StockWriteGuard::register();
MizzeySite\Stock\StockFigures::register();
MizzeySite\Stock\Sheet\SheetRows::register();
MizzeySite\Stock\Sheet\StockSheetScreen::register();
MizzeySite\Cart\CartLimits::register();
MizzeySite\Cart\CartChanges::register();
MizzeySite\Cart\RemovedLines::register();
MizzeySite\Cart\CartStock::register();
MizzeySite\Cart\CartAttention::register();
MizzeySite\Cart\AddToCartStock::register();
MizzeySite\Cart\CartLines::register();
MizzeySite\Cart\BuyNow::register();
MizzeySite\Cart\CartMerge::register();
MizzeySite\Cart\GuestCartRetention::register();
MizzeySite\Cart\FreeShippingProgress::register();
MizzeySite\Cart\CartSuggestions::register();
MizzeySite\Cart\PopularNow::register();
MizzeySite\Cart\SavedForLater::register();
MizzeySite\Cart\SavedRoutes::register();
// The checkout: the Egyptian address and stock reserved at placement (#255). See specs/019-checkout.
MizzeySite\Checkout\EgyptianAddress::register();
// The Address step of the checkout, answered in place or by a plain post (specs/074 slice 1).
MizzeySite\Checkout\CheckoutAddress::register();
MizzeySite\Checkout\CheckoutShipping::register();
MizzeySite\Checkout\CheckoutPayment::register();
// The order received page: who sees the order, the revisit gate and the account offer (specs/074 slice 4).
MizzeySite\Checkout\OrderReceived::register();
MizzeySite\Checkout\OrderStock::register();
// Place Order pressed twice makes one order (PAY-05): specs/028.
MizzeySite\Checkout\CheckoutOnce::register();
// The wishlist and recently viewed lists (WISH-01 to WISH-04, WISH-07; B17). See specs/015-wishlist.
MizzeySite\Wishlist\Wishlist::register();
MizzeySite\Wishlist\RecentlyViewed::register();
MizzeySite\Wishlist\WishlistRoutes::register();
MizzeySite\Wishlist\WishlistPage::register();
// The page cache's checks before a page is kept, and its purge on every change a page shows (NFR-02). The cache
// itself answers from wp-content/advanced-cache.php, before WordPress; see mizzey-site/dropins/README.md.
MizzeySite\Performance\PageCache::register();
MizzeySite\Performance\PageCachePurge::register();
MizzeySite\Orders\CancellationField::register();
// One button for each next step under the order screen's status, through the same guard (specs/084, ADM-87).
MizzeySite\Orders\NextSteps::register();
MizzeySite\Orders\StockPutBack::register();

// The promotion engine: WooCommerce coupons plus the settings they lack (automatic, start date, maximum discount,
// minimum items, first order only). PROMO-01 to PROMO-23, specs/011-promotion-engine.
MizzeySite\Promotions\PromotionSettings::register();
MizzeySite\Promotions\PromotionRules::register();
MizzeySite\Promotions\DiscountCap::register();
MizzeySite\Promotions\AutomaticPromotions::register();
MizzeySite\Promotions\Combination::register();
MizzeySite\Promotions\WelcomeDiscount::register();
MizzeySite\Orders\RefundIntegrity::register();

// Bosta through its plugin, inside Mizzey's carrier layer: SHIP-01 to SHIP-17. See specs/041-bosta.
MizzeySite\Shipping\CarrierStatus::register();
MizzeySite\Shipping\CodReconciliation::register();
// Placing an order never waits on Bosta: its courier calls run from the queue. See specs/080-checkout-never-waits-bosta.
MizzeySite\Shipping\BostaQueue::register();
MizzeySite\Admin\AdminLook::register();
MizzeySite\Admin\PluginAdminStyles::register();
MizzeySite\Admin\OrderListTidy::register();
MizzeySite\Admin\OrderListColumns::register();
// The store's own settings pages, in the CoreX menu, and the old addresses sent on to them. See specs/092-mizzey-admin-section.
MizzeySite\Admin\StoreFrame::register();
MizzeySite\Shipping\DeliveryEstimate::register();
MizzeySite\Orders\RefundReference::register();

// Accounts: email verification state, marketing consent, phone sign-in, sign-in links (#305). See specs/017-accounts.
MizzeySite\Accounts\VerificationOnRegistration::register();
MizzeySite\Accounts\MarketingConsent::register();
MizzeySite\Accounts\PhoneSignIn::register();
// The Create an account tab's name and terms box: the server refuses a registration without the terms (specs/068).
MizzeySite\Accounts\RegistrationForm::register();
MizzeySite\Accounts\PasswordRules::register();
MizzeySite\Accounts\CompleteProfile::register();
MizzeySite\Accounts\AccountAccess::register();
MizzeySite\Security\PrivateDoor::register();
MizzeySite\Accounts\DisplayName::register();
// The drawn reset screens: one password field, the address on the confirmation, expired told from used (specs/068).
MizzeySite\Accounts\PasswordResetForm::register();
// The card's sign-in link request: answered before the page is drawn, then redirected, so a refresh sends nothing (specs/068).
MizzeySite\Accounts\LinkRequestForm::register();
// The registration's code step: Create an account holds the registration until its email code is confirmed (specs/068).
MizzeySite\Accounts\CodeStep::register();
// The card's forms answered in place: the same handlers, the last page given as JSON to a request marked in place (specs/068).
MizzeySite\Accounts\InPlace::register();
MizzeySite\Accounts\Profile::register();
// Contact details compared as one however typed: orders keep the mobile form and the email's key (ADM-157, BR-001).
MizzeySite\Accounts\CustomerKey::register();
MizzeySite\Accounts\SignInLink::register();
// Google sign-in, one account per email (AUTH-10, AUTH-13; D-24). See specs/024-google-sign-in.
MizzeySite\Accounts\GoogleSignIn::register();
// Email codes: a registration held until its address is confirmed, the email change, their limits (AUTH-05, AUTH-08,
// ACCT-02; D-37). See specs/068-email-code-sign-in.
MizzeySite\Accounts\PendingRegistration::register();

// The catalogue import specification and validation pass, Developer-operated only: MIG-01, MIG-03, MIG-04,
// MIG-06, MIG-19, specs/006-catalogue-import-spec. Nothing is hooked on a web request.
if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('mizzey catalogue', MizzeySite\Catalogue\Import\Cli\CatalogueCommand::class);
    // The Arabic storefront's records and settings, run at release: specs/003-information-architecture-urls.
    WP_CLI::add_command('mizzey assistant', MizzeySite\Assistant\Cli\AssistantCommand::class);
    WP_CLI::add_command('mizzey languages', MizzeySite\I18n\Cli\LanguagesCommand::class);
    // `wp mizzey error-page logo`: the error page's copy of the store's logo, made again.
    WP_CLI::add_command('mizzey error-page logo', static function (): void {
        MizzeySite\Storefront\SiteLogo::copy() ? WP_CLI::success(__('The error page has the logo of the store.', 'mizzey-site')) : WP_CLI::warning(__('The store has no logo the error page can use: its name stands there.', 'mizzey-site'));
    });
    // `wp mizzey search reindex`: the product search's index rebuilt whole (specs/058).
    WP_CLI::add_command('mizzey search reindex', static function (): void {
        MizzeySite\Search\SearchIndex::install();
        WP_CLI::success(sprintf('%d product records indexed.', MizzeySite\Search\SearchIndex::reindexAll()));
    });
    // A preview or a validation run writes nothing to the catalogue, the load of WordPress included: the guard is
    // installed here, as this plugin loads, so WooCommerce's work on `init` is covered too.
    $mizzey_cli_arguments = WP_CLI::get_runner()->arguments;
    if (array_slice($mizzey_cli_arguments, 0, 2) === ['mizzey', 'catalogue'] && in_array($mizzey_cli_arguments[2] ?? '', ['preview', 'validate'], true)) {
        MizzeySite\Catalogue\Import\CatalogueWriteGuard::installForBootstrap();
    }
    unset($mizzey_cli_arguments);
}

// Product reviews: eligibility by delivered purchase (D-17), moderation, the rating, the invitation. REV-01 to REV-05,
// specs/020-reviews.
MizzeySite\Reviews\ReviewEligibility::register();
MizzeySite\Reviews\ReviewModeration::register();
MizzeySite\Reviews\ReviewInvitation::register();
MizzeySite\SecondRelease\ReleaseSwitch::register();
MizzeySite\SecondRelease\Reorder::register();
MizzeySite\SecondRelease\PrivacyRequests::register();
MizzeySite\SecondRelease\NotificationPreferences::register();
MizzeySite\SecondRelease\CustomerMetrics::register();
// Photos in reviews, a recorded gift (D-23). See specs/025-review-photos.
MizzeySite\Reviews\ReviewPhotos::register();

// Customer emails: the Shipped email and the mail transport. NOTF-01 to NOTF-13, specs/021-emails.
MizzeySite\Emails\Shipped::register();
MizzeySite\Emails\Transport::register();
// An email that fails never stops the order it is about, the emails the store does not use, and the subjects of the
// order emails. NOTF-02 to NOTF-13, specs/077 slice 6.
MizzeySite\Emails\SafeSend::register();
MizzeySite\Emails\HeldOffEmails::register();
MizzeySite\Emails\OrderSubjects::register();
// The code that confirms an email address, in the shared email layout. AUTH-05, AUTH-08, ACCT-02, specs/068 slice 2.
MizzeySite\Emails\CodeMail::register();
// The Order confirmed email, WooCommerce's processing-order email drawn in the shared layout. NOTF-02, specs/077 slice 1.
MizzeySite\Emails\OrderConfirmed::register();
// Payment failed, payment being confirmed, On its way, Delivered and Refund, drawn in the same layout. NOTF-03, NOTF-04,
// NOTF-06, NOTF-08, NOTF-12, specs/077 slice 2; the note and the Order details, NOTF-11, slice 6.
MizzeySite\Emails\OrderUpdates::register();
// The Welcome email, WooCommerce's new-account email drawn in the same layout with the first-order gift. NOTF-01,
// specs/077 slice 3.
MizzeySite\Emails\AccountWelcome::register();
// The account letters: reset and set password, password and email address changed, the privacy emails, drawn the
// same way (the sign-in link and Stay in touch send through them too). NOTF-01, AUTH-05, AUTH-08, specs/077 slice 5.
MizzeySite\Emails\LetterMail::register();
// Every email to staff, WooCommerce's and WordPress's included, in the one staff layout. NOTF-05, NOTF-13, specs/077
// slice 6.
MizzeySite\Emails\StaffMail::register();
MizzeySite\Emails\StaffNotices::register();

// The account area: the address book, order tracking and the wishlist page. ACCT-01 to ACCT-08, specs/022-my-account.
MizzeySite\Address\AddressDirectory::register();
MizzeySite\Address\AddressDirectoryAdmin::register();
MizzeySite\Address\CourierAddress::register();
MizzeySite\Account\AddressBook::register();
MizzeySite\Account\AddressForm::register();
MizzeySite\Account\AccountPages::register();
MizzeySite\Accounts\TrackOrder::register();
MizzeySite\Account\CustomerRecords::register();
// The invoice (ADM-92), downloaded by staff and from the account (ACCT-12). See specs/023-invoice.
MizzeySite\Invoices\InvoiceSettings::register();
MizzeySite\Invoices\InvoiceNumber::register();
MizzeySite\Invoices\InvoiceRoutes::register();
MizzeySite\Orders\PackingSlip::register();
MizzeySite\Orders\ShipmentBox::register();
MizzeySite\Orders\OrderFilters::register();

// The payment layer around the provider's gateway: every callback verified, matched to its order and applied once;
// the payment record on the order; refunds counted once. PAY-01 to PAY-08, PAY-13 to PAY-17, PAY-19, specs/028-payments.
add_action('plugins_loaded', [MizzeySite\Payments\PaymentGate::class, 'register'], 20);
MizzeySite\Payments\PaymentRecord::register();
MizzeySite\Payments\RefundLedger::register();
// PayTabs, the card provider, offered to the gate only when its keys are in wp-config.php. specs/073-paytabs-payments.
MizzeySite\Payments\PayTabs\PayTabsProvider::register();
MizzeySite\Payments\PayTabs\PayTabsCheckout::register();
