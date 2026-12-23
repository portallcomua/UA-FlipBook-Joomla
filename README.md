UA FlipBook for Joomla 4.4/5/6. Self-hosted PDF catalogs, multiple folders per catalog, individually selected PDFs, local PDF.js runtime, responsive page reader. FREE: 2 catalogs / 10 PDFs per catalog. PRO: unlimited. Cover page selection, Pay Box whitelist support, and Project Manager admin footer ads. PayBox service slug: ua-flipbook-joomla. Joomla updates via GitHub Releases and updates.xml. Install package through Joomla System > Install > Extensions. Create catalog in Components > UA FlipBook and display it using a native menu item of type UA FlipBook Catalog.

## Embedding a catalog in an article

Install the companion Joomla content plugin from the GitHub Release asset
`plg_content_uaflipbook-VERSION.zip`, then enable **Content - UA FlipBook** in
System → Manage → Plugins. In an article, insert `{uaflipbook id=1}` (replace
1 with the catalog ID shown in Components → UA FlipBook). The same tag can be
placed between paragraphs. The component's Preview link opens the public
frontend, not the administrator view.


## Joomla Smart Search and Google indexing

The release includes the **Smart Search - UA FlipBook** finder plugin. Install the component, then install and enable the companion asset `plg_finder_uaflipbooksearch-VERSION.zip` once. In Components → Smart Search, run **Index**. The plugin extracts text from selected, text-based PDFs and adds it to Joomla's native Finder index; changes to catalog records trigger reindex events. Image-only/scanned PDFs require OCR before their text can be searched.

PDF cards are rendered in server HTML with direct links to the original PDF files. Google can index public PDF files natively when the server serves them as `application/pdf` and robots rules do not block crawling. The component does not guarantee indexing or ranking by Google.

Each catalogue supports custom display titles for PDFs, a chosen cover PDF and cover page, 2–6 columns, and Cards / Magazine / List layouts. The frontend does not add a separate search box; document search is handled by Joomla Smart Search.
