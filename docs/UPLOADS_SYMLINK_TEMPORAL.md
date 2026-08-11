# Uploads TEST — solución TRANSITORIA (no arquitectura SaaS final)

## Objetivo

Que el contenedor TEST lea las fotos desde el tenant:

`/opt/nexora/tenants/test-fuentecabrina/uploads/products/`

sin modificar `compose.yaml`.

## Por qué no basta un symlink

El contenedor monta solo `/opt/nexora/apps/fuente-cabrina-test` → `/var/www/html`.
Un symlink host hacia `/opt/nexora/tenants/...` **queda roto dentro del
contenedor** (esa ruta no existe en su namespace).

## Estado actual (transitorio)

`mount --bind` del directorio tenant sobre la app:

```bash
mkdir -p /opt/nexora/apps/fuente-cabrina-test/uploads
mount --bind \
  /opt/nexora/tenants/test-fuentecabrina/uploads \
  /opt/nexora/apps/fuente-cabrina-test/uploads
# Tras crear el bind, reiniciar el contenedor TEST (propagación rprivate):
docker restart fuente-cabrina-test
```

Fuente de verdad de archivos: carpeta del tenant.
Vista en app/contenedor: `/var/www/html/uploads/products/`.

## Arquitectura SaaS final (futuro)

`UPLOADS_PATH` debe resolverse al volumen/carpeta del tenant por
configuración o mount del orquestador. **No** symlinks ni bind ad-hoc
dentro del árbol de código de la app.

## Rollback

```bash
umount /opt/nexora/apps/fuente-cabrina-test/uploads
rmdir /opt/nexora/apps/fuente-cabrina-test/uploads   # solo si quedó vacío
docker restart fuente-cabrina-test
```

No borrar `/opt/nexora/tenants/test-fuentecabrina/uploads`.
