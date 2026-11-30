#!/bin/bash

clear

# 1. Categorías (catálogo para la relación 1:N)
php artisan usim:crud Catalog/CategoryManager \
  --with-stack=json \
  --fields="code:string,name:string,description:text?,active:bool" \
  --force

# 2. Etiquetas (catálogo para la relación M:N)
php artisan usim:crud Catalog/TagManager \
  --with-stack=json \
  --fields="slug:string,name:string,active:bool" \
  --force

# 3. Productos (con Imagen + 1:N Category + M:N Tags) y descubrimiento de rutas
php artisan usim:crud Catalog/ProductManager \
  --with-stack=json \
  --fields="image:image,sku:string,name:string,price:float,active:bool,categoryId:one(Catalog/CategoryService),tagIds:many(Catalog/TagService),notes:text?" \
  --force \
  --discover
