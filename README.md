UA FlipBook for Joomla 4.4/5/6. Self-hosted PDF catalogs, multiple folders per catalog, individually selected PDFs, local PDF.js runtime, responsive page reader. FREE: 2 catalogs / 10 PDFs per catalog. PRO: unlimited. Cover page selection, Pay Box whitelist support, and Project Manager admin footer ads. PayBox service slug: ua-flipbook-joomla. Joomla updates via one GitHub Release component package; companion Content and Smart Search plugins are installed, enabled and updated automatically by the component. Install package through Joomla System > Install > Extensions. Create catalog in Components > UA FlipBook and display it using a native menu item of type UA FlipBook Catalog.

## Embedding a catalog in an article

The component package automatically installs and enables **Content - UA FlipBook**. No separate plugin installation is required. In an article, insert `{uaflipbook id=1}` (replace
1 with the catalog ID shown in Components → UA FlipBook). The same tag can be
placed between paragraphs. The component's Preview link opens the public
frontend, not the administrator view.


## Joomla Smart Search and Google indexing

The component package automatically installs and enables the **Smart Search - UA FlipBook** finder plugin. Both companion plugins are updated whenever the component is updated; Joomla shows only one UA FlipBook update entry. In Components → Smart Search, run **Index**. The plugin extracts text from selected, text-based PDFs and adds it to Joomla's native Finder index; changes to catalog records trigger reindex events. Image-only/scanned PDFs require OCR before their text can be searched.

PDF cards are rendered in server HTML with direct links to the original PDF files. Google can index public PDF files natively when the server serves them as `application/pdf` and robots rules do not block crawling. The component does not guarantee indexing or ranking by Google.

Each catalogue supports custom display titles for PDFs, a chosen cover PDF and cover page, 2–6 columns, and Cards / Magazine / List layouts. The frontend does not add a separate search box; document search is handled by Joomla Smart Search.


## CSV import and export (v1.2.7)

From the component dashboard, export the current catalog assignments to CSV. The file includes:
- `file_id`: stable row identifier (keep it when editing the path);
- `catalog_id`: existing catalog ID; leave empty for a new catalog;
- `catalog_action`: `create`, `update`, or `none`;
- `catalog_title`, `catalog_description`, `catalog_published` (0 keeps a catalog unpublished);
- `file_path` (relative to Joomla root), `file_url` (reference URL), `pdf_title`, `file_published`;
- preview and display settings.

For an unassigned PDF, fill in `catalog_title`, keep `catalog_action=create`, and set `file_published=1` to add it to a new catalog. Import verifies that each local path points to a readable PDF inside the Joomla root. A row with `file_published=0` is not assigned. Removing a PDF row from an edited catalog removes only its catalog assignment; it never deletes the physical PDF. A catalog with `catalog_action=none` keeps its catalog settings while its PDF assignments can be edited.

### Release validation

The 1.2.7 build validates the PDF viewer fallback and CSV catalog import/export before packaging.

### CSV export response fix (1.2.8)

The CSV download is emitted as a raw attachment after clearing Joomla output buffers, bypassing the HTML document renderer. The release validation checks this response path.
