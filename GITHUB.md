# Criar o repositório remoto

O token local não tem permissão `createRepository` na org. Crie manualmente:

```bash
gh repo create agtiengbr/aggoogleshopping-woocommerce --private --source=. --remote=origin --push
```

Ou no GitHub UI: New repository → `agtiengbr/aggoogleshopping-woocommerce`, depois:

```bash
git remote add origin git@github.com:agtiengbr/aggoogleshopping-woocommerce.git
git push -u origin main
```
