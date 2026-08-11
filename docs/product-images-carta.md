# Imágenes de producto — Carta QR

## Convención de archivos

- Carpeta tenant: `{UPLOADS_PATH}/products/` o `{BASE_PATH}/uploads/products/`
- Nombre: `<slug-producto>.webp` (también `.jpg`, `.jpeg`, `.png`)
- Slug: normalizado desde el **nombre** del producto (sin IDs numéricos)

## URL pública

`/product-image.php?f=<slug>.webp&v=<filemtime>`

No se abre `/uploads/` en Nginx. Solo el endpoint controlado.

## Fallback

Si no hay archivo: logo SVG `assets/images/fuente-cabrina-logo.svg`.

## Colisiones de slug

Productos activos con el mismo slug (p.ej. `CROISSANT` / `Croissant` → `croissant`) se reportan en `slug_collisions` de la API. La carta no se bloquea. Si existe una única imagen para ese slug, la comparten.

**Fase SaaS:** migrar a identificador persistente de imagen/producto (no solo slug de nombre).

## Symlink TEST (transitorio)

En TEST se usa temporalmente:

```bash
ln -s /opt/nexora/tenants/test-fuentecabrina/uploads \
      /opt/nexora/apps/fuente-cabrina-test/uploads
```

Esto **no** es la arquitectura SaaS final. En multi-tenant, `UPLOADS_PATH` debe resolverse al volumen/carpeta del tenant por configuración o mount.

Rollback del symlink (solo si es symlink):

```bash
rm /opt/nexora/apps/fuente-cabrina-test/uploads
```
