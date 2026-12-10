# OpenEuropa Whitelabel Helper

This module offers some additional functionality that might come in useful when
theming an OpenEuropa website.

### Twig helpers
#### bcl_timeago filter
Filters a timestamp in "time ago" format, result can be something like "8 hours ago".
```
node.getCreatedTime|bcl_timeago
```
#### bcl_footer_links function
Processes oe_corporate_blocks links to make them compatible with BCL formatting.
```
bcl_footer_links(links)
```
#### bcl_block function
Builds the render array for a block.
```
bcl_block(block)
```


### Document metadata

When OpenEuropa Media is enabled, document media have four optional, translatable
fields on their edit form:

- `oe_w_document_description`: a plain text description.
- `oe_w_document_reference`: the document reference number.
- `oe_w_document_first_published`: an explicit first publication date.
- `oe_w_document_last_updated`: an explicit document update date.

Empty fields are omitted from the file component. Dates use the configurable
`oe_whitelabel_document` date format, which defaults to `d/m/Y`. Date-only values
retain their calendar day regardless of the site's time zone. Translation rows
use the dates entered for that media translation.

On existing sites, run database updates and rebuild caches to install the fields
and editor widgets. Existing widget customisations and hidden fields are retained.
