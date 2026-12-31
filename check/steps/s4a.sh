new='assets config public/favicon.ico public/favicon.png src templates translations :!config/packages/synergy.yaml'
git ls-files --others --exclude-standard -- $new
