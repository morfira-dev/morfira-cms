<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Cms\Content\Domain\PageRepository;
use Cms\Content\Domain\PageTemplateRepository;
use Cms\Content\Domain\PageReviewRepository;
use Cms\Content\Infrastructure\Persistence\DoctrinePageRepository;
use Cms\Content\Infrastructure\Persistence\DoctrinePageTemplateRepository;
use Cms\Content\Infrastructure\Persistence\DoctrinePageReviewRepository;
use Cms\Publishing\Domain\PublishedPageRepository;
use Cms\Publishing\Domain\ImportedRedirectRepository;
use Cms\Publishing\Infrastructure\Persistence\DoctrineImportedRedirectRepository;
use Cms\Publishing\Infrastructure\Persistence\DoctrinePublishedPageRepository;
use Cms\Identity\Application\PasswordHasher;
use Cms\Identity\Domain\UserRepository;
use Cms\Identity\Infrastructure\Persistence\DoctrineUserRepository;
use Cms\Identity\Infrastructure\Security\SymfonyPasswordHasher;
use Cms\Media\Application\ImageProcessor;
use Cms\Media\Application\PrivateImageProcessor;
use Cms\Media\Domain\MediaAssetRepository;
use Cms\Media\Infrastructure\Image\LocalGdImageProcessor;
use Cms\Media\Infrastructure\Image\LocalPrivateImageProcessor;
use Cms\Media\Infrastructure\Persistence\DoctrineMediaAssetRepository;
use Cms\Navigation\Domain\NavigationMenuRepository;
use Cms\Navigation\Domain\PublishedNavigationRepository;
use Cms\Navigation\Infrastructure\Persistence\DoctrineNavigationMenuRepository;
use Cms\Navigation\Infrastructure\Persistence\DoctrinePublishedNavigationRepository;
use Cms\Schema\Domain\ContentTypeRepository;
use Cms\Schema\Infrastructure\Persistence\DoctrineContentTypeRepository;
use Cms\Content\Domain\EntryRepository;
use Cms\Content\Infrastructure\Persistence\DoctrineEntryRepository;
use Cms\Publishing\Domain\PublishedEntryRepository;
use Cms\Publishing\Infrastructure\Persistence\DoctrinePublishedEntryRepository;
use Cms\Publishing\Domain\PublicationScheduleRepository;
use Cms\Publishing\Infrastructure\Persistence\DoctrinePublicationScheduleRepository;
use Cms\Taxonomy\Domain\TaxonomyRepository;
use Cms\Taxonomy\Infrastructure\Persistence\DoctrineTaxonomyRepository;
use Cms\Schema\Application\RelationTargetLookup;
use Cms\Content\Infrastructure\Persistence\DoctrineRelationTargetLookup;
use Cms\Content\Application\ContentDeletionGateway;
use Cms\Content\Application\ContentMediaUsageLookup;
use Cms\Content\Application\PageSectionUsageLookup;
use Cms\Content\Application\Import\WordPressExportSource;
use Cms\Content\Application\Import\WordPressImportLedger;
use Cms\Content\Application\Import\WordPressImportRunHistory;
use Cms\Content\Application\Import\WordPressRemoteMedia;
use Cms\Content\Application\Import\WordPressStudioRestSource;
use Cms\Content\Application\RichTextSanitizer;
use Cms\Content\Infrastructure\Import\DoctrineWordPressImportLedger;
use Cms\Content\Infrastructure\Import\DoctrineWordPressImportRunHistory;
use Cms\Content\Infrastructure\Import\WordPressExportReader;
use Cms\Content\Infrastructure\Import\WordPressRestJsonTransport;
use Cms\Content\Infrastructure\Import\WordPressRestReader;
use Cms\Content\Infrastructure\Import\WordPressRestTransport;
use Cms\Content\Infrastructure\Import\WordPressRemoteMediaDownloader;
use Cms\Content\Infrastructure\Persistence\DoctrineContentDeletionGateway;
use Cms\Content\Infrastructure\Html\SymfonyRichTextSanitizer;
use Cms\Settings\Domain\SiteSettingsRepository;
use Cms\Settings\Infrastructure\Persistence\DoctrineSiteSettingsRepository;
use Cms\Content\Infrastructure\Persistence\DoctrineContentMediaUsageLookup;
use Cms\Content\Infrastructure\Persistence\DoctrinePageSectionUsageLookup;
use Cms\Publishing\Application\PublishedMediaUsageLookup;
use Cms\Publishing\Infrastructure\Persistence\DoctrinePublishedMediaUsageLookup;
use Cms\Extensions\Application\ExtensionBundleRegistry;
use Cms\Extensions\Application\ExtensionCatalog;
use Cms\Extensions\Application\ExtensionInstallTransaction;
use Cms\Extensions\Application\InstallDeclarativeExtension;
use Cms\Extensions\Application\PagePublishedHookBus;
use Cms\Extensions\Application\RemoteExtensionCatalogSource;
use Cms\Extensions\Infrastructure\CompositeExtensionCatalog;
use Cms\Extensions\Infrastructure\CoreExtension;
use Cms\Extensions\Infrastructure\DoctrineExtensionBundleRegistry;
use Cms\Extensions\Infrastructure\DoctrineExtensionInstallTransaction;
use Cms\Extensions\Infrastructure\HttpsRemoteExtensionCatalogSource;
use Cms\Extensions\Infrastructure\RegisteredExtensionCatalog;
use Cms\Extensions\Infrastructure\SynchronousPagePublishedHookBus;
use Cms\Theme\Application\ThemeCatalog;
use Cms\Theme\Application\InstallTheme;
use Cms\Theme\Application\RemoteThemeCatalogSource;
use Cms\Theme\Domain\InstalledThemeRepository;
use Cms\Theme\Infrastructure\BuiltInThemeCatalog;
use Cms\Theme\Infrastructure\CompositeThemeCatalog;
use Cms\Theme\Infrastructure\DoctrineInstalledThemeRepository;
use Cms\Theme\Infrastructure\HttpsRemoteThemeCatalogSource;
use Cms\Content\Domain\ReusableSectionRepository;
use Cms\Content\Infrastructure\Persistence\DoctrineReusableSectionRepository;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\env;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    $services
        ->load('Cms\\', '../src/')
        ->exclude([
            '../src/Kernel.php',
            '../src/**/Domain/',
        ]);

    $services->alias(PageRepository::class, DoctrinePageRepository::class);
    $services->alias(PageTemplateRepository::class, DoctrinePageTemplateRepository::class);
    $services->alias(PageReviewRepository::class, DoctrinePageReviewRepository::class);
    $services->alias(PublishedPageRepository::class, DoctrinePublishedPageRepository::class);
    $services->alias(ImportedRedirectRepository::class, DoctrineImportedRedirectRepository::class);
    $services->alias(UserRepository::class, DoctrineUserRepository::class);
    $services->alias(PasswordHasher::class, SymfonyPasswordHasher::class);
    $services->alias(MediaAssetRepository::class, DoctrineMediaAssetRepository::class);
    $services->alias(ImageProcessor::class, LocalGdImageProcessor::class);
    $services->alias(PrivateImageProcessor::class, LocalPrivateImageProcessor::class);
    $services->alias(NavigationMenuRepository::class, DoctrineNavigationMenuRepository::class);
    $services->alias(PublishedNavigationRepository::class, DoctrinePublishedNavigationRepository::class);
    $services->alias(ContentTypeRepository::class, DoctrineContentTypeRepository::class);
    $services->alias(EntryRepository::class, DoctrineEntryRepository::class);
    $services->alias(PublishedEntryRepository::class, DoctrinePublishedEntryRepository::class);
    $services->alias(PublicationScheduleRepository::class, DoctrinePublicationScheduleRepository::class);
    $services->alias(TaxonomyRepository::class, DoctrineTaxonomyRepository::class);
    $services->alias(RelationTargetLookup::class, DoctrineRelationTargetLookup::class);
    $services->alias(ContentDeletionGateway::class, DoctrineContentDeletionGateway::class);
    $services->alias(WordPressExportSource::class, WordPressExportReader::class);
    $services->alias(WordPressImportLedger::class, DoctrineWordPressImportLedger::class);
    $services->alias(WordPressImportRunHistory::class, DoctrineWordPressImportRunHistory::class);
    $services->alias(WordPressRestJsonTransport::class, WordPressRestTransport::class);
    $services->alias(WordPressStudioRestSource::class, WordPressRestReader::class);
    $services->alias(WordPressRemoteMedia::class, WordPressRemoteMediaDownloader::class);
    $services->alias(RichTextSanitizer::class, SymfonyRichTextSanitizer::class);
    $services->alias(SiteSettingsRepository::class, DoctrineSiteSettingsRepository::class);
    $services->alias(ContentMediaUsageLookup::class, DoctrineContentMediaUsageLookup::class);
    $services->alias(PageSectionUsageLookup::class, DoctrinePageSectionUsageLookup::class);
    $services->alias(PublishedMediaUsageLookup::class, DoctrinePublishedMediaUsageLookup::class);
    $services->alias(ExtensionCatalog::class, CompositeExtensionCatalog::class);
    $services->alias(ExtensionBundleRegistry::class, DoctrineExtensionBundleRegistry::class);
    $services->alias(ExtensionInstallTransaction::class, DoctrineExtensionInstallTransaction::class);
    $services->set(InstallDeclarativeExtension::class)->arg('$trusted', service(RegisteredExtensionCatalog::class));
    $services->alias(PagePublishedHookBus::class, SynchronousPagePublishedHookBus::class);
    $services->alias(ThemeCatalog::class, CompositeThemeCatalog::class);
    $services->alias(InstalledThemeRepository::class, DoctrineInstalledThemeRepository::class);
    $services->set(InstallTheme::class)->arg('$builtInThemes', service(BuiltInThemeCatalog::class));
    $services->alias(RemoteThemeCatalogSource::class, HttpsRemoteThemeCatalogSource::class);
    $services->set(HttpsRemoteThemeCatalogSource::class)
        ->arg('$url', env('default::CMS_THEME_CATALOG_URL'))
        ->arg('$sha256', env('default::CMS_THEME_CATALOG_SHA256'));
    $services->alias(RemoteExtensionCatalogSource::class, HttpsRemoteExtensionCatalogSource::class);
    $services->set(HttpsRemoteExtensionCatalogSource::class)
        ->arg('$url', env('default::CMS_EXTENSION_CATALOG_URL'))
        ->arg('$sha256', env('default::CMS_EXTENSION_CATALOG_SHA256'));
    $services->alias(ReusableSectionRepository::class, DoctrineReusableSectionRepository::class);
    $services->set(RegisteredExtensionCatalog::class)
        ->arg('$providers', tagged_iterator('cms.extension'));
    $services->set(SynchronousPagePublishedHookBus::class)
        ->arg('$subscribers', tagged_iterator('cms.extension.page_published'));
    $services->set(CoreExtension::class)
        ->tag('cms.extension')
        ->tag('cms.extension.page_published');
};
