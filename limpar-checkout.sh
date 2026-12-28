#!/usr/bin/env bash
# Git for Windows. Não lê nem envia o conteúdo dos arquivos excluídos.
set -euo pipefail
case "${OSTYPE:-}" in msys*|cygwin*) export PATH="/mingw64/bin:/usr/bin:/bin:$PATH" ;; esac
export GIT_NO_REPLACE_OBJECTS=1
falhar() { printf '\nInterrompido. %s\n' "$1" >&2; exit 1; }
dir='C:/xampp/htdocs/ofertas'
url='git@github.com:andreghenssler2/checkout.git'
antigo='be60a0fc46c82c4a393cb5698039afb8baa6cf73'
pai='414eed224201043d98fde29cc8a58ceda09ade15'
arquivos=(banco.sql checkout-correcao-publicacao-v2.2.3.zip checkout-modal-ofertas-v2.2.5.zip checkout-ofertas-do-mes-v2.2.2.zip)
[[ -z "${GIT_DIR:-}${GIT_WORK_TREE:-}${GIT_INDEX_FILE:-}" ]] || falhar 'Use um terminal Git sem redirecionamento de pasta ou indice.'
cd "$dir" || falhar 'Nao encontrei a pasta ofertas.'
[[ "$(git rev-parse --show-toplevel)" == "$dir" && -d .git ]] || falhar 'Raiz Git diferente da pasta ofertas.'
[[ "$(git remote get-url --all origin)" == "$url" && "$(git remote get-url --push --all origin)" == "$url" ]] || falhar 'O remoto origin nao e o checkout esperado.'
[[ "$(git config --get --bool remote.origin.mirror || true)" != true ]] || falhar 'O remoto esta configurado como espelho.'
[[ "$(git symbolic-ref -q HEAD)" == refs/heads/main ]] || falhar 'A branch atual deve ser main.'
for estado in MERGE_HEAD CHERRY_PICK_HEAD REVERT_HEAD rebase-apply rebase-merge sequencer; do
    [[ ! -e "$(git rev-parse --git-path "$estado")" ]] || falhar 'Existe outra operacao Git em andamento.'
done
printf 'Conferindo a main no GitHub...\n'
git fetch --no-tags origin main
remoto=$(git rev-parse FETCH_HEAD)
atual=$(git rev-parse HEAD)
if [[ "$atual" == "$remoto" && "$atual" != "$antigo" ]] && git cat-file -e HEAD:.gitignore 2>/dev/null && [[ -z "$(git ls-tree --name-only HEAD -- "${arquivos[@]}")" ]] && git check-ignore -q -- banco.sql && git check-ignore -q -- checkout-modal-ofertas-v2.2.5.zip; then
    printf 'Os arquivos ja estao fora da main e as regras estao ativas.\n'
    exit 0
fi
[[ "$atual" == "$antigo" ]] || falhar 'A main local mudou. Nenhum envio foi feito.'
[[ "$(git show -s --format=%P "$antigo")" == "$pai" ]] || falhar 'Historico inesperado.'
[[ ! -e .gitignore && ! -L .gitignore ]] || falhar 'Ja existe um .gitignore local. Ele foi preservado.'
git diff --cached --quiet HEAD -- || falhar 'Existem alteracoes preparadas para commit. Elas foram preservadas.'
git ls-files --error-unmatch -- "${arquivos[@]}" >/dev/null || falhar 'A lista de arquivos mudou.'
tmp=$(mktemp -d)
trap 'rm -f -- "$tmp/index" "$tmp/index.lock" "$tmp/regras"; rmdir "$tmp" 2>/dev/null || true' EXIT
printf '%s\n' '# Exportação local do banco de dados' '/banco.sql' '' '# Pacotes de atualização locais do checkout' '/checkout-*.zip' > "$tmp/regras"
# Monta uma cópia do índice em uma pasta temporária. Não inclui modificações locais.
arvore=$(
    export GIT_INDEX_FILE="$tmp/index"
    git read-tree "$antigo" || exit 1
    git rm -q --cached -- "${arquivos[@]}" || exit 1
    blob=$(git hash-object -w --stdin < "$tmp/regras") || exit 1
    git update-index --add --cacheinfo "100644,$blob,.gitignore" || exit 1
    git write-tree
)
[[ -n "$arvore" ]] || falhar 'A arvore nova nao foi montada.'
esperado=$(printf '%s\n' .gitignore "${arquivos[@]}" | LC_ALL=C sort)
obtido=$(git diff --no-renames --name-only "$antigo" "$arvore" | LC_ALL=C sort)
[[ "$obtido" == "$esperado" ]] || falhar 'Outra alteracao foi detectada.'
[[ -z "$(git ls-tree --name-only "$arvore" -- "${arquivos[@]}")" ]] || falhar 'A lista de exclusoes nao confere.'
printf '\nAlteracoes exclusivas no Git. As copias locais serao preservadas.\n'
git --no-pager diff --no-renames --name-status "$antigo" "$arvore"
if [[ "$remoto" == "$antigo" ]]; then
    novo=$(git show -s --format=%B "$antigo" | GIT_AUTHOR_NAME="$(git show -s --format=%an "$antigo")" GIT_AUTHOR_EMAIL="$(git show -s --format=%ae "$antigo")" GIT_AUTHOR_DATE="$(git show -s --format=%aI "$antigo")" git commit-tree "$arvore" -p "$pai" -F -)
    [[ "$(git rev-parse "$novo^{tree}")" == "$arvore" && "$(git show -s --format=%P "$novo")" == "$pai" ]] || falhar 'Falha ao validar o novo commit.'
    printf '\nSubstituindo apenas be60a0f na main de andreghenssler2/checkout...\n'
    git push --no-follow-tags --force-with-lease="refs/heads/main:$antigo" origin "$novo:refs/heads/main" || falhar 'O GitHub recusou o envio. O repositorio local continua intacto.'
elif [[ "$(git rev-parse "$remoto^{tree}")" == "$arvore" && "$(git show -s --format=%P "$remoto")" == "$pai" ]]; then
    novo=$remoto
    printf 'A limpeza ja foi publicada. Sincronizando a copia local.\n'
else
    falhar 'A main remota mudou. Nao vou sobrescrever outro commit.'
fi
git fetch --no-tags origin main
[[ "$(git rev-parse FETCH_HEAD)" == "$novo" ]] || falhar 'A main remota mudou durante a verificacao.'
[[ "$(git symbolic-ref -q HEAD)" == refs/heads/main && "$(git rev-parse HEAD)" == "$antigo" && ! -e .gitignore && ! -L .gitignore ]] || falhar 'A limpeza foi publicada, mas sua pasta local mudou. Verifique o status.'
git diff --cached --quiet HEAD -- || falhar 'A limpeza foi publicada, mas existem alteracoes locais preparadas.'
# Atualiza somente os cinco caminhos no índice. Restaura apenas o novo .gitignore no disco.
git update-ref -m 'Limpar arquivos locais do checkout' refs/heads/main "$novo" "$antigo"
git restore --staged --source="$novo" -- .gitignore "${arquivos[@]}"
git restore --worktree --source="$novo" -- .gitignore
git diff --cached --quiet HEAD -- || falhar 'Verifique o indice local.'
[[ "$(git rev-parse HEAD)" == "$(git rev-parse origin/main)" ]] || falhar 'Verifique a referencia origin/main.'
for p in "${arquivos[@]}"; do git check-ignore -q -- "$p" || falhar 'Verifique as regras do .gitignore.'; done
git status -sb --untracked-files=no
printf '\nConcluido. Commit local e remoto %s. Codigo preservado.\n' "$novo"
printf 'Nao publique branches antigas ou backups. Revise as credenciais expostas.\n'
