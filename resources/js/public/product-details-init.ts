/**
 * Direct public-menu entry: binds the shared product-details
 * enhancement to this document. The owner appearance preview skips this
 * entry and binds the same initializer from the parent instead (its
 * iframe blocks its own scripts).
 */
import { initProductDetails } from './product-details';

initProductDetails(document);
