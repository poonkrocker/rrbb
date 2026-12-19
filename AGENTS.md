---
description: Convenciones de ramas Git y publicación para el repositorio poonkrocker/rrbb (Arrabbiata).
---

# Reglas de Git y Ramas — Arrabbiata (`rrbb`)

- **Alias de rama (`RDI` = `home-rediseno`)**: Cuando el usuario diga **«RDI»** o **«rdi»**, se refiere siempre a la rama existente `home-rediseno` (vinculada al entorno de pruebas `/rdi` en Ferozo). No crear una rama separada llamada `rdi` salvo pedido explícito.
- **Push por defecto a `home-rediseno`**: Al finalizar y verificar cambios en este repositorio, commitear únicamente los archivos modificados de la tarea (sin tocar datos no solicitados como `data/pizzas_semana_*.json`) y hacer `git push origin home-rediseno` de forma automática, salvo que el usuario indique lo contrario.
- **Protección de `main`**: Nunca commitear ni pushear directamente a `main` sin confirmación explícita del usuario.
